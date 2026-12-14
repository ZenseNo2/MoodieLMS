<?php

namespace Tests\Feature;

use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use App\Services\GradebookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Lecturers grade short-answer and essay answers (FR-19). */
class QuizGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $ani;

    private User $budi;

    private Course $course;

    private Quiz $quiz;

    private Question $tf;       // 1 point, auto-graded

    private Question $short;    // 2 points

    private Question $essay;    // 5 points

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->ani = User::factory()->create(['name' => 'Ani Lestari']);
        $this->budi = User::factory()->create(['name' => 'Budi Santoso']);
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->ani)
            ->withMember($this->budi)
            ->create();
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $this->quiz = Quiz::create(['section_id' => $section->id, 'title' => 'Kuis Basis Data', 'max_attempts' => 1]);

        $this->tf = Question::create(['course_id' => $this->course->id, 'type' => 'tf', 'text' => 'SQL itu bahasa kueri.', 'points' => 1]);
        $this->short = Question::create(['course_id' => $this->course->id, 'type' => 'short', 'text' => 'Singkatan DBMS?', 'points' => 2]);
        $this->essay = Question::create(['course_id' => $this->course->id, 'type' => 'essay', 'text' => 'Jelaskan normalisasi.', 'points' => 5]);
        $this->quiz->questions()->attach([$this->tf->id => ['position' => 0], $this->short->id => ['position' => 1], $this->essay->id => ['position' => 2]]);
    }

    /** A finished attempt: TF right (1 point), short and essay waiting for the lecturer. */
    private function finishedAttempt(User $student, ?string $finishedAt = null): QuizAttempt
    {
        $attempt = QuizAttempt::create(['quiz_id' => $this->quiz->id, 'user_id' => $student->id,
            'started_at' => now()->subHour(), 'finished_at' => $finishedAt ?? now(), 'score' => 1]);
        AttemptAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $this->tf->id, 'points_awarded' => 1]);
        AttemptAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $this->short->id, 'answer_text' => 'Database Management System']);
        AttemptAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $this->essay->id, 'answer_text' => 'Normalisasi mengurangi redundansi.']);

        return $attempt;
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/quizzes/{$this->quiz->id}".$path;
    }

    private function grade(QuizAttempt $attempt, array $points, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->lecturer)->put($this->url("/attempts/{$attempt->id}/grade"), ['points' => $points]);
    }

    public function test_lecturer_sees_all_attempts_and_which_need_grading(): void
    {
        $ani = $this->finishedAttempt($this->ani);
        QuizAttempt::create(['quiz_id' => $this->quiz->id, 'user_id' => $this->budi->id, 'started_at' => now()]);   // in progress

        $this->actingAs($this->lecturer)->get($this->url('/attempts'))
            ->assertOk()->assertSee('Ani Lestari')->assertSee('Budi Santoso')->assertSee(__('In progress'));

        $this->actingAs($this->lecturer)->get($this->url('/attempts?filter=ungraded'))
            ->assertOk()->assertSee('Ani Lestari')->assertDontSee('Budi Santoso');

        $this->actingAs($this->lecturer)->get($this->url())->assertSee($this->url('/attempts'));
        $this->actingAs($this->lecturer)->get($this->url("/attempts/{$ani->id}"))
            ->assertOk()->assertSee('name="points['.$this->essay->id.']"', false)->assertDontSee('name="points['.$this->tf->id.']"', false);
    }

    public function test_lecturer_grades_written_answers_and_the_student_is_notified(): void
    {
        Notification::fake();
        $ani = $this->finishedAttempt($this->ani, now()->subMinutes(10)->toDateTimeString());
        $budi = $this->finishedAttempt($this->budi);

        // Grading only part of it keeps it "to grade" and sends nothing yet.
        $this->grade($ani, [$this->short->id => '2'])->assertSessionHasNoErrors();
        $this->assertTrue($ani->fresh()->needsGrading());
        $this->assertSame('3.00', $ani->fresh()->score);
        Notification::assertNothingSent();

        // Finishing it notifies the student and moves on to the next attempt to grade.
        $this->grade($ani, [$this->short->id => '2', $this->essay->id => '3.5', $this->tf->id => '0'])
            ->assertRedirect($this->url("/attempts/{$budi->id}"));

        $ani->refresh();
        $this->assertFalse($ani->needsGrading());
        $this->assertSame('6.50', $ani->score);                                   // 1 + 2 + 3.5; the TF stays automatic
        Notification::assertSentTo($this->ani, CourseActivityNotification::class, fn ($n) => $n->kind === 'grade');
        Notification::assertNotSentTo($this->budi, CourseActivityNotification::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'quiz.graded', 'subject_id' => $ani->id]);

        // The last one goes back to the list.
        $this->grade($budi, [$this->short->id => 0, $this->essay->id => 5])->assertRedirect($this->url('/attempts'));
    }

    public function test_points_must_fit_the_question(): void
    {
        $attempt = $this->finishedAttempt($this->ani);

        $this->grade($attempt, [$this->short->id => '3', $this->essay->id => '-1'])
            ->assertSessionHasErrors(['points.'.$this->short->id, 'points.'.$this->essay->id]);
        $this->grade($attempt, [$this->essay->id => '2.555'])->assertSessionHasErrors('points.'.$this->essay->id);

        $this->assertTrue($attempt->fresh()->needsGrading());
        $this->assertSame('1.00', $attempt->fresh()->score);
    }

    public function test_only_finished_attempts_are_graded_and_only_by_course_lecturers(): void
    {
        $running = QuizAttempt::create(['quiz_id' => $this->quiz->id, 'user_id' => $this->budi->id, 'started_at' => now()]);
        $this->grade($running, [$this->essay->id => 5])->assertSessionHas('error');

        $attempt = $this->finishedAttempt($this->ani);
        foreach ([$this->ani, $this->budi, User::factory()->lecturer()->create()] as $user) {
            $this->grade($attempt, [$this->essay->id => 5], $user)->assertForbidden();
            $this->actingAs($user)->get($this->url('/attempts'))->assertForbidden();
        }
        $this->assertSame('1.00', $attempt->fresh()->score);

        $this->actingAs($this->ani)->get($this->url("/attempts/{$attempt->id}"))
            ->assertOk()->assertDontSee('name="points['.$this->essay->id.']"', false);
    }

    public function test_graded_quiz_counts_fully_in_the_gradebook(): void
    {
        $attempt = $this->finishedAttempt($this->ani);
        $service = app(GradebookService::class);
        $key = 'q'.$this->quiz->id;

        $before = $service->grades($service->items($this->course), collect([$this->ani->id]))[$this->ani->id]['cells'][$key];
        $this->assertSame(GradebookService::STATUS_PENDING, $before->status);

        $this->grade($attempt, [$this->short->id => 2, $this->essay->id => 4]);

        $after = $service->grades($service->items($this->course), collect([$this->ani->id]))[$this->ani->id]['cells'][$key];
        $this->assertSame(GradebookService::STATUS_GRADED, $after->status);
        $this->assertSame(7.0, $after->score);
    }
}
