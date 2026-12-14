<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use App\Models\Whiteboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Courses, sections and enrollment (FR-07 to FR-11). */
class CourseTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $outsider;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create(['code' => 'IF4102', 'enrollment_key' => 'if4102-2026']);
    }

    private function courseForm(array $overrides = []): array
    {
        return array_merge([
            'code' => 'if4199',
            'name' => 'Kecerdasan Buatan',
            'description' => 'Pengantar AI.',
            'semester' => 'Gasal 2026/2027',
            'enrollment_key' => 'ai-2026',
            'is_visible' => '1',
        ], $overrides);
    }

    public function test_lecturer_creates_a_course_and_becomes_its_lecturer_with_a_whiteboard(): void
    {
        $this->actingAs($this->lecturer)->get('/courses/create')->assertOk();

        $response = $this->actingAs($this->lecturer)->post('/courses', $this->courseForm());

        $course = Course::where('code', 'IF4199')->firstOrFail();
        $response->assertRedirect('/courses/'.$course->id);
        $this->assertTrue($course->hasLecturer($this->lecturer));
        $this->assertSame($this->lecturer->id, $course->created_by);
        $this->assertTrue(Whiteboard::where('course_id', $course->id)->exists());
        $this->actingAs($this->lecturer)->get('/courses/'.$course->id)->assertOk()->assertSee('Kecerdasan Buatan');
    }

    public function test_students_cannot_create_courses_and_codes_are_unique(): void
    {
        $this->actingAs($this->student)->get('/courses/create')->assertForbidden();
        $this->actingAs($this->student)->post('/courses', $this->courseForm())->assertForbidden();

        $this->actingAs($this->lecturer)->post('/courses', $this->courseForm(['code' => 'IF4102']))->assertSessionHasErrors('code');
    }

    public function test_lecturer_edits_hides_and_archives_own_course_only(): void
    {
        $this->actingAs($this->lecturer)->put('/courses/'.$this->course->id, $this->courseForm([
            'code' => 'IF4102', 'name' => 'Basis Data Lanjut', 'is_visible' => '0', 'archived' => '1',
        ]))->assertRedirect();

        $this->course->refresh();
        $this->assertSame('Basis Data Lanjut', $this->course->name);
        $this->assertFalse($this->course->is_visible);
        $this->assertNotNull($this->course->archived_at);

        $other = User::factory()->lecturer()->create();
        $this->actingAs($other)->get('/courses/'.$this->course->id.'/edit')->assertForbidden();
        $this->actingAs($this->student)->put('/courses/'.$this->course->id, $this->courseForm(['code' => 'IF4102']))->assertForbidden();
    }

    public function test_hidden_course_is_not_shown_to_students(): void
    {
        $this->course->update(['is_visible' => false]);

        $this->actingAs($this->student)->get('/courses')->assertOk()->assertDontSee($this->course->name);
        $this->actingAs($this->student)->get('/courses/'.$this->course->id)->assertForbidden();
        $this->actingAs($this->lecturer)->get('/courses/'.$this->course->id)->assertOk();
    }

    public function test_sections_are_added_renamed_and_reordered(): void
    {
        $base = '/courses/'.$this->course->id.'/sections';
        foreach (['Minggu 1', 'Minggu 2', 'Minggu 3'] as $title) {
            $this->actingAs($this->lecturer)->post($base, ['title' => $title])->assertRedirect();
        }
        [$one, $two, $three] = $this->course->sections()->get()->all();

        $this->actingAs($this->lecturer)->put("$base/{$two->id}", ['title' => 'Minggu 2: SQL'])->assertRedirect();
        $this->actingAs($this->lecturer)->post("$base/{$three->id}/move", ['direction' => 'up'])->assertRedirect();

        // Order is stored, so it is the same after a reload.
        $this->assertSame(['Minggu 1', 'Minggu 3', 'Minggu 2: SQL'], $this->course->sections()->pluck('title')->all());

        $this->actingAs($this->student)->post($base, ['title' => 'Hack'])->assertForbidden();
        $this->actingAs($this->student)->put("$base/{$one->id}", ['title' => 'Hack'])->assertForbidden();
    }

    public function test_section_of_another_course_is_404(): void
    {
        $other = Course::factory()->withMember($this->lecturer, Enrollment::ROLE_LECTURER)->create();
        $section = Section::create(['course_id' => $other->id, 'title' => 'Lain', 'position' => 0]);

        $this->actingAs($this->lecturer)->put('/courses/'.$this->course->id.'/sections/'.$section->id, ['title' => 'X'])->assertNotFound();
    }

    public function test_student_joins_with_the_enrollment_key(): void
    {
        $this->actingAs($this->outsider)->post('/courses/join', ['code' => 'IF4102', 'key' => 'salah'])->assertSessionHasErrors('key');
        $this->assertFalse($this->course->hasMember($this->outsider));

        $this->actingAs($this->outsider)->post('/courses/join', ['code' => 'if4102', 'key' => 'if4102-2026'])
            ->assertRedirect('/courses/'.$this->course->id);
        $this->assertTrue($this->course->hasMember($this->outsider));
        $this->assertFalse($this->course->hasLecturer($this->outsider));

        // Joining again does not create a second enrollment.
        $this->actingAs($this->outsider)->post('/courses/join', ['code' => 'IF4102', 'key' => 'if4102-2026'])->assertRedirect();
        $this->assertSame(1, Enrollment::where('course_id', $this->course->id)->where('user_id', $this->outsider->id)->count());
    }

    public function test_hidden_or_archived_courses_cannot_be_joined(): void
    {
        $this->course->update(['archived_at' => now()]);

        $this->actingAs($this->outsider)->post('/courses/join', ['code' => 'IF4102', 'key' => 'if4102-2026'])->assertSessionHasErrors('key');
        $this->assertFalse($this->course->hasMember($this->outsider));
    }

    public function test_lecturer_adds_and_removes_students_and_sees_participants(): void
    {
        $url = '/courses/'.$this->course->id.'/participants';

        $this->actingAs($this->lecturer)->post($url, ['nrp_nip' => $this->outsider->nrp_nip, 'role_in_course' => 'student'])->assertRedirect();
        $this->assertTrue($this->course->hasMember($this->outsider));

        $this->actingAs($this->lecturer)->get($url)->assertOk()->assertSee($this->outsider->name)->assertSee($this->student->name);

        $this->actingAs($this->lecturer)->delete("$url/{$this->outsider->id}")->assertRedirect();
        $this->assertFalse($this->course->hasMember($this->outsider));

        // Inactive users cannot be added; students cannot manage participants.
        $inactive = User::factory()->inactive()->create();
        $this->actingAs($this->lecturer)->post($url, ['nrp_nip' => $inactive->nrp_nip, 'role_in_course' => 'student'])->assertSessionHasErrors('nrp_nip');
        $this->actingAs($this->student)->post($url, ['nrp_nip' => $this->outsider->nrp_nip, 'role_in_course' => 'student'])->assertForbidden();
        $this->actingAs($this->student)->delete("$url/{$this->lecturer->id}")->assertForbidden();
        $this->actingAs($this->outsider)->get($url)->assertForbidden();
    }

    public function test_lecturer_cannot_remove_another_lecturer_but_admin_can(): void
    {
        $co = User::factory()->lecturer()->create();
        $this->course->members()->attach($co->id, ['role_in_course' => Enrollment::ROLE_LECTURER, 'enrolled_at' => now()]);
        $url = '/courses/'.$this->course->id.'/participants/'.$co->id;

        $this->actingAs($this->lecturer)->delete($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete($url)->assertRedirect();
        $this->assertFalse($this->course->hasMember($co));
    }
}
