<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 08:00:00', 'UTC'));

        $lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create(['locale' => 'en']);
        $course = Course::factory()
            ->withMember($lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create(['code' => 'IF4101']);
        $this->section = Section::create(['course_id' => $course->id, 'title' => 'Minggu 1']);
    }

    public function test_dashboard_renders_the_calendar_with_this_months_events(): void
    {
        Assignment::create(['section_id' => $this->section->id, 'title' => 'Tugas 1', 'due_at' => '2026-12-14 09:00:00']);

        $this->actingAs($this->student)->get('/dashboard')
            ->assertOk()
            ->assertSee('id="deadline-calendar"', false)
            ->assertSee('"month":"2026-12"', false)
            ->assertSee('"today":"2026-12-12"', false)
            ->assertSee('Tugas 1');
    }

    public function test_events_use_jakarta_dates(): void
    {
        // 20:00 UTC on the 14th is 03:00 WIB on the 15th.
        Assignment::create(['section_id' => $this->section->id, 'title' => 'Late night', 'due_at' => '2026-12-14 20:00:00']);

        $this->actingAs($this->student)->getJson('/calendar/events?month=2026-12')
            ->assertOk()
            ->assertJsonPath('events.0.date', '2026-12-15')
            ->assertJsonPath('events.0.time', '03:00')
            ->assertJsonPath('events.0.type', 'assignment');
    }

    public function test_month_view_includes_quizzes_status_and_other_months_on_request(): void
    {
        $done = Assignment::create(['section_id' => $this->section->id, 'title' => 'Done one', 'due_at' => '2026-12-20 09:00:00']);
        Submission::create(['assignment_id' => $done->id, 'user_id' => $this->student->id, 'submitted_at' => now()]);
        Assignment::create(['section_id' => $this->section->id, 'title' => 'Missed one', 'due_at' => '2026-12-05 09:00:00']);
        Quiz::create(['section_id' => $this->section->id, 'title' => 'Kuis 1', 'close_at' => '2026-12-18 14:00:00']);
        Assignment::create(['section_id' => $this->section->id, 'title' => 'January task', 'due_at' => '2027-01-20 09:00:00']);

        $events = collect($this->actingAs($this->student)->getJson('/calendar/events?month=2026-12')->json('events'))->keyBy('title');

        $this->assertTrue($events['Done one']['done']);
        $this->assertTrue($events['Missed one']['overdue']);
        $this->assertSame('quiz', $events['Kuis 1']['type']);
        $this->assertArrayNotHasKey('January task', $events->all());

        $this->actingAs($this->student)->getJson('/calendar/events?month=2027-01')
            ->assertJsonPath('month', '2027-01')
            ->assertJsonFragment(['title' => 'January task']);
    }

    public function test_only_the_users_own_courses_are_shown(): void
    {
        $other = Course::factory()->create();
        $otherSection = Section::create(['course_id' => $other->id, 'title' => 'X']);
        Assignment::create(['section_id' => $otherSection->id, 'title' => 'Not mine', 'due_at' => '2026-12-15 09:00:00']);

        $this->actingAs($this->student)->getJson('/calendar/events?month=2026-12')
            ->assertOk()
            ->assertJsonMissing(['title' => 'Not mine']);
    }

    public function test_bad_month_is_rejected_and_guests_are_redirected(): void
    {
        $this->actingAs($this->student)->getJson('/calendar/events?month=12-2026')->assertUnprocessable();
        auth()->logout();
        $this->get('/calendar/events')->assertRedirect('/login');
    }
}
