<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ForumPost;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Announcements (FR-25) and the course forum (FR-26). */
class AnnouncementAndForumTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $classmate;

    private User $outsider;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->classmate = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->withMember($this->classmate)
            ->create();
    }

    public function test_lecturer_posts_an_announcement_students_are_notified_and_see_it(): void
    {
        Notification::fake();
        $url = '/courses/'.$this->course->id.'/announcements';

        $this->actingAs($this->lecturer)->post($url, ['title' => 'Kuis Jumat', 'body' => 'Kuis dimulai jam 9.'])->assertRedirect($url);

        Notification::assertSentTo([$this->student, $this->classmate], CourseActivityNotification::class,
            fn ($n) => $n->kind === 'announcement' && $n->url === route('courses.announcements.index', $this->course));
        Notification::assertNotSentTo($this->lecturer, CourseActivityNotification::class);

        $this->actingAs($this->student)->get('/courses/'.$this->course->id)->assertSee('Kuis Jumat');
        $this->actingAs($this->student)->get('/dashboard')->assertSee('Kuis Jumat');
        $this->actingAs($this->student)->get($url)->assertOk()->assertSee('Kuis dimulai jam 9.');
    }

    public function test_students_cannot_post_or_delete_announcements(): void
    {
        $url = '/courses/'.$this->course->id.'/announcements';
        $this->actingAs($this->student)->post($url, ['title' => 'X', 'body' => 'Y'])->assertForbidden();

        $announcement = Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'title' => 'A', 'body' => 'B']);
        $this->actingAs($this->student)->delete("$url/{$announcement->id}")->assertForbidden();
        $this->actingAs($this->lecturer)->delete("$url/{$announcement->id}")->assertRedirect();
        $this->assertModelMissing($announcement);
    }

    public function test_members_start_threads_and_reply_outsiders_cannot(): void
    {
        $url = '/courses/'.$this->course->id.'/forum';

        $this->actingAs($this->student)->post($url, ['title' => 'Tanya ERD', 'body' => 'Kardinalitas?'])->assertRedirect();
        $thread = ForumPost::threads()->firstOrFail();

        $this->actingAs($this->classmate)->post("$url/{$thread->id}/replies", ['body' => '1 ke banyak'])->assertRedirect();
        $this->assertSame(1, $thread->replies()->count());

        $this->actingAs($this->student)->get($url)->assertOk()->assertSee('Tanya ERD');
        $this->actingAs($this->student)->get("$url/{$thread->id}")->assertOk()->assertSee('1 ke banyak');

        $this->actingAs($this->outsider)->get($url)->assertForbidden();
        $this->actingAs($this->outsider)->post("$url/{$thread->id}/replies", ['body' => 'spam'])->assertForbidden();
    }

    public function test_author_and_lecturer_delete_posts_others_cannot(): void
    {
        $url = '/courses/'.$this->course->id.'/forum';
        $thread = ForumPost::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'title' => 'T', 'body' => 'B']);
        $reply = ForumPost::create(['course_id' => $this->course->id, 'user_id' => $this->classmate->id, 'parent_id' => $thread->id, 'body' => 'R']);

        $this->actingAs($this->student)->delete("$url/{$reply->id}")->assertForbidden();
        $this->actingAs($this->classmate)->delete("$url/{$reply->id}")->assertRedirect();
        $this->assertModelMissing($reply);

        $this->actingAs($this->lecturer)->delete("$url/{$thread->id}")->assertRedirect($url);
        $this->assertModelMissing($thread);
    }
}
