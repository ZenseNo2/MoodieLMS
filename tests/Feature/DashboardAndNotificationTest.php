<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\ChatMessage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use App\Support\CourseNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;
    private User $student;
    private Course $course;
    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create(['name' => 'Dr. Sari']);
        $this->student = User::factory()->create(['locale' => 'en']);
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create(['code' => 'IF4101', 'name' => 'Pemrograman Web']);
        $this->section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1']);
    }

    public function test_student_dashboard_shows_courses_deadlines_and_announcements(): void
    {
        Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas Soon', 'due_at' => now()->addDays(2)]);
        Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas Later', 'due_at' => now()->addDays(60)]);
        Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'title' => 'Kelas pindah', 'body' => 'Ruang 101']);
        ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'body' => 'Halo']);

        $this->actingAs($this->student)->get('/dashboard')
            ->assertOk()
            ->assertSee('Pemrograman Web')
            ->assertSee('Dr. Sari')
            ->assertSee('Tugas Soon')
            ->assertDontSee('Tugas Later')
            ->assertSee('Kelas pindah')
            ->assertSee(__('Unread chat messages', [], 'en'));
    }

    public function test_submitted_assignments_are_marked_done(): void
    {
        $assignment = Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas Soon', 'due_at' => now()->addDays(2)]);
        Submission::create(['assignment_id' => $assignment->id, 'user_id' => $this->student->id, 'submitted_at' => now()]);

        $this->actingAs($this->student)->get('/dashboard')->assertSee('Submitted');
    }

    public function test_other_courses_stay_hidden(): void
    {
        Course::factory()->create(['name' => 'Kursus Rahasia']);

        $this->actingAs($this->student)->get('/dashboard')->assertDontSee('Kursus Rahasia');
        $this->actingAs($this->student)->get('/courses')->assertDontSee('Kursus Rahasia');
    }

    public function test_admin_dashboard_shows_site_numbers(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'en']);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Inactive accounts')->assertSee('Latest activity');
    }

    public function test_course_home_is_members_only(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($this->student)->get("/courses/{$this->course->id}")->assertOk()->assertSee('Pemrograman Web');
        $this->actingAs($outsider)->get("/courses/{$this->course->id}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get("/courses/{$this->course->id}")->assertOk();
    }

    public function test_course_notifier_reaches_students_only_and_renders_in_their_language(): void
    {
        $material = Material::create(['section_id' => $this->section->id, 'type' => 'link', 'title' => 'Slide 1', 'url' => 'https://example.com']);
        $indoStudent = User::factory()->create(['locale' => 'id']);
        $this->course->members()->attach($indoStudent->id, ['role_in_course' => 'student', 'enrolled_at' => now()]);

        $sent = CourseNotifier::toStudents($this->course, CourseActivityNotification::newMaterial($material));

        $this->assertSame(2, $sent);
        $this->assertSame(0, $this->lecturer->notifications()->count());

        $this->actingAs($this->student)->get('/notifications')->assertSee('New material: Slide 1');
        $this->actingAs($indoStudent)->get('/notifications')->assertSee('Materi baru: Slide 1');
    }

    public function test_opening_a_notification_marks_it_read_and_redirects(): void
    {
        $assignment = Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas 1']);
        CourseNotifier::toUser($this->student, CourseActivityNotification::newAssignment($assignment));
        $notification = $this->student->notifications()->first();

        $this->actingAs($this->student)->get('/dashboard')->assertSee('count-pill', false);

        $this->actingAs($this->student)->get("/notifications/{$notification->id}/open")
            ->assertRedirect(route('courses.show', $this->course));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_mark_all_read(): void
    {
        $submission = Submission::create([
            'assignment_id' => Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas 1'])->id,
            'user_id' => $this->student->id, 'submitted_at' => now(), 'score' => 90,
        ]);
        $announcement = Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'title' => 'A', 'body' => 'B']);

        CourseNotifier::toUser($this->student, CourseActivityNotification::gradeReleased($submission));
        CourseNotifier::toStudents($this->course, CourseActivityNotification::newAnnouncement($announcement));
        $this->assertSame(2, $this->student->unreadNotifications()->count());

        $this->actingAs($this->student)->post('/notifications/read-all');
        $this->assertSame(0, $this->student->unreadNotifications()->count());
    }

    public function test_users_cannot_open_other_peoples_notifications(): void
    {
        $assignment = Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas 1']);
        CourseNotifier::toUser($this->student, CourseActivityNotification::newAssignment($assignment));
        $notification = $this->student->notifications()->first();

        $this->actingAs($this->lecturer)->get("/notifications/{$notification->id}/open")->assertNotFound();
    }
}
