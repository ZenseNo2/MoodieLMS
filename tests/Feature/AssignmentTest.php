<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Assignments: create, edit, delete and view (FR-14). */
class AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $outsider;

    private Course $course;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create();
        $this->section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/assignments".$path;
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'section_id' => $this->section->id,
            'title' => 'Tugas 1: ERD',
            'instructions' => "Buat ERD.\nKumpulkan PDF.",
            'open_at' => '2026-12-20T08:00',
            'due_at' => '2026-12-27T23:59',
            'max_score' => 100,
            'allowed_types' => ['pdf', 'zip'],
        ], $overrides);
    }

    private function makeAssignment(array $attributes = []): Assignment
    {
        return Assignment::create(array_merge([
            'section_id' => $this->section->id,
            'title' => 'Tugas Lama',
            'max_score' => 100,
            'due_at' => now()->addWeek(),
        ], $attributes));
    }

    public function test_lecturer_creates_an_assignment_and_students_are_notified(): void
    {
        Notification::fake();

        $response = $this->actingAs($this->lecturer)->post($this->url(), $this->validForm());

        $assignment = Assignment::firstOrFail();
        $response->assertRedirect($this->url('/'.$assignment->id));

        $this->assertSame('Tugas 1: ERD', $assignment->title);
        $this->assertSame('pdf,zip', $assignment->allowed_types);
        // Typed in WIB (UTC+7), stored in UTC.
        $this->assertSame('2026-12-27 16:59:00', $assignment->due_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 01:00:00', $assignment->open_at->utc()->format('Y-m-d H:i:s'));

        Notification::assertSentTo($this->student, CourseActivityNotification::class,
            fn ($n) => $n->kind === 'assignment' && str_ends_with($n->url, '/assignments/'.$assignment->id));
        Notification::assertNotSentTo([$this->lecturer, $this->outsider], CourseActivityNotification::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'assignment.created', 'subject_id' => $assignment->id]);
    }

    public function test_dates_and_file_types_are_optional(): void
    {
        $this->actingAs($this->lecturer)
            ->post($this->url(), $this->validForm(['open_at' => '', 'due_at' => '', 'allowed_types' => null]))
            ->assertSessionHasNoErrors();

        $assignment = Assignment::firstOrFail();
        $this->assertNull($assignment->due_at);
        $this->assertNull($assignment->allowed_types);
        $this->assertSame(config('moodie.assignments.file_types'), $assignment->allowedExtensions());
    }

    public function test_form_is_validated(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), $this->validForm([
            'title' => '',
            'due_at' => '2026-12-19T08:00',          // before open_at
            'max_score' => 0,
            'allowed_types' => ['exe'],
        ]))->assertSessionHasErrors(['title', 'due_at', 'max_score', 'allowed_types.0']);

        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_section_must_belong_to_the_same_course(): void
    {
        $otherCourse = Course::factory()->withMember($this->lecturer, Enrollment::ROLE_LECTURER)->create();
        $otherSection = Section::create(['course_id' => $otherCourse->id, 'title' => 'Lain', 'position' => 0]);

        $this->actingAs($this->lecturer)
            ->post($this->url(), $this->validForm(['section_id' => $otherSection->id]))
            ->assertSessionHasErrors('section_id');
    }

    public function test_only_course_lecturers_and_admins_manage_assignments(): void
    {
        $assignment = $this->makeAssignment();
        $otherLecturer = User::factory()->lecturer()->create();

        foreach ([$this->student, $this->outsider, $otherLecturer] as $user) {
            $this->actingAs($user)->get($this->url('/create'))->assertForbidden();
            $this->actingAs($user)->post($this->url(), $this->validForm())->assertForbidden();
            $this->actingAs($user)->get($this->url("/{$assignment->id}/edit"))->assertForbidden();
            $this->actingAs($user)->put($this->url("/{$assignment->id}"), $this->validForm())->assertForbidden();
            $this->actingAs($user)->delete($this->url("/{$assignment->id}"))->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get($this->url('/create'))->assertOk();
        $this->assertDatabaseCount('assignments', 1);
    }

    public function test_members_see_the_assignment_and_outsiders_do_not(): void
    {
        $assignment = $this->makeAssignment(['instructions' => '<script>alert(1)</script>']);

        $this->actingAs($this->student)->get($this->url("/{$assignment->id}"))
            ->assertOk()
            ->assertSee('Tugas Lama')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee($this->url("/{$assignment->id}/edit"));

        $this->actingAs($this->lecturer)->get($this->url("/{$assignment->id}"))
            ->assertOk()
            ->assertSee($this->url("/{$assignment->id}/edit"));

        $this->actingAs($this->outsider)->get($this->url("/{$assignment->id}"))->assertForbidden();
    }

    public function test_assignment_of_another_course_is_not_found_through_this_course(): void
    {
        $otherCourse = Course::factory()->create();
        $otherSection = Section::create(['course_id' => $otherCourse->id, 'title' => 'Lain', 'position' => 0]);
        $foreign = Assignment::create(['section_id' => $otherSection->id, 'title' => 'Rahasia', 'max_score' => 100]);

        $this->actingAs($this->lecturer)->get($this->url("/{$foreign->id}"))->assertNotFound();
        $this->actingAs($this->lecturer)->delete($this->url("/{$foreign->id}"))->assertNotFound();
        $this->assertDatabaseHas('assignments', ['id' => $foreign->id]);
    }

    public function test_lecturer_edits_and_deletes_an_assignment(): void
    {
        $assignment = $this->makeAssignment();

        $this->actingAs($this->lecturer)->get($this->url("/{$assignment->id}/edit"))->assertOk()->assertSee('Tugas Lama');

        $this->actingAs($this->lecturer)
            ->put($this->url("/{$assignment->id}"), $this->validForm(['title' => 'Tugas Baru', 'max_score' => 50]))
            ->assertRedirect($this->url("/{$assignment->id}"));
        $this->assertSame('Tugas Baru', $assignment->fresh()->title);
        $this->assertSame(50, $assignment->fresh()->max_score);

        $this->actingAs($this->lecturer)->delete($this->url("/{$assignment->id}"))
            ->assertRedirect("/courses/{$this->course->id}");
        $this->assertDatabaseMissing('assignments', ['id' => $assignment->id]);
    }

    public function test_course_page_lists_assignments_and_only_lecturers_get_the_add_link(): void
    {
        $this->makeAssignment(['title' => 'Tugas Rekursi']);
        $addLink = $this->url('/create?section='.$this->section->id);

        $this->actingAs($this->student)->get("/courses/{$this->course->id}")
            ->assertOk()->assertSee('Tugas Rekursi')->assertDontSee($addLink);

        $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}")
            ->assertOk()->assertSee('Tugas Rekursi')->assertSee($addLink);
    }

    public function test_status_helpers(): void
    {
        $notOpen = $this->makeAssignment(['open_at' => now()->addDay(), 'due_at' => now()->addWeek()]);
        $open = $this->makeAssignment(['open_at' => now()->subDay(), 'due_at' => now()->addDay()]);
        $late = $this->makeAssignment(['due_at' => now()->subMinute()]);

        $this->assertFalse($notOpen->hasOpened());
        $this->assertTrue($open->hasOpened());
        $this->assertFalse($open->isPastDue());
        $this->assertTrue($late->isPastDue());
    }
}
