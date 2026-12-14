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
use App\Services\QuizAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Students take quizzes; multiple choice and true/false are graded automatically (FR-17, FR-18, FR-20). */
class QuizAttemptTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $classmate;

    private Course $course;

    private Quiz $quiz;

    private Question $mc;          // 2 points, right answer "SELECT"

    private Question $tf;          // 1 point, right answer True

    private Question $essay;       // 5 points, graded by hand

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();                     // timers count in whole seconds
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->classmate = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->withMember($this->classmate)
            ->create();
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $this->quiz = Quiz::create([
            'section_id' => $section->id, 'title' => 'Kuis SQL', 'max_attempts' => 2, 'time_limit_min' => 20,
            'open_at' => now()->subHour(), 'close_at' => now()->addDay(),
        ]);

        $this->mc = $this->question('mc', 'Perintah untuk mengambil data?', 2, [['INSERT', false], ['SELECT', true], ['DROP', false]]);
        $this->tf = $this->question('tf', 'SQL adalah bahasa kueri.', 1, [[Question::TRUE_TEXT, true], [Question::FALSE_TEXT, false]]);
        $this->essay = $this->question('essay', 'Jelaskan normalisasi.', 5);
    }

    private function question(string $type, string $text, float $points, array $options = []): Question
    {
        $question = Question::create(['course_id' => $this->course->id, 'type' => $type, 'text' => $text, 'points' => $points]);
        foreach ($options as [$optionText, $right]) {
            $question->options()->create(['text' => $optionText, 'is_correct' => $right]);
        }
        $this->quiz->questions()->attach($question->id, ['position' => $this->quiz->questions()->count()]);

        return $question->load('options');
    }

    private function option(Question $question, string $text): int
    {
        return $question->options->firstWhere('text', $text)->id;
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/quizzes/{$this->quiz->id}".$path;
    }

    private function start(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->student)->post($this->url('/attempts'));
    }

    private function startAttempt(?User $user = null): QuizAttempt
    {
        $this->start($user);

        return QuizAttempt::where('user_id', ($user ?? $this->student)->id)->latest('id')->firstOrFail();
    }

    private function send(QuizAttempt $attempt, array $answers, string $action = 'save', ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->student)
            ->post($this->url("/attempts/{$attempt->id}"), ['answers' => $answers, 'action' => $action]);
    }

    public function test_student_starts_an_attempt_and_sees_the_questions_without_the_answers(): void
    {
        $response = $this->start();

        $attempt = QuizAttempt::firstOrFail();
        $response->assertRedirect($this->url("/attempts/{$attempt->id}"));

        $this->actingAs($this->student)->get($this->url("/attempts/{$attempt->id}"))
            ->assertOk()
            ->assertSee('Perintah untuk mengambil data?')
            ->assertSee('SELECT')
            ->assertSee('Jelaskan normalisasi.')
            ->assertDontSee('is_correct')
            ->assertSee('data-seconds-left="1200"', false);       // 20 minutes
    }

    public function test_starting_again_resumes_the_attempt_in_progress(): void
    {
        $first = $this->startAttempt();
        $this->start()->assertRedirect($this->url("/attempts/{$first->id}"));

        $this->assertSame(1, QuizAttempt::count());
    }

    public function test_student_cannot_start_when_the_quiz_is_not_available(): void
    {
        $this->quiz->update(['open_at' => now()->addHour()]);
        $this->start()->assertSessionHas('error');

        $this->quiz->update(['open_at' => now()->subHour(), 'close_at' => now()->subMinute()]);
        $this->start()->assertSessionHas('error');

        $this->quiz->update(['close_at' => null]);
        $this->quiz->questions()->detach();
        $this->start()->assertSessionHas('error');

        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_attempts_are_limited(): void
    {
        foreach ([1, 2] as $n) {
            $this->send($this->startAttempt(), [], 'finish');
        }

        $this->start()->assertSessionHas('error');
        $this->assertSame(2, QuizAttempt::count());
    }

    public function test_only_enrolled_students_take_quizzes(): void
    {
        $this->start($this->lecturer)->assertForbidden();
        $this->start(User::factory()->admin()->create())->assertForbidden();
        $this->start(User::factory()->create())->assertForbidden();

        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_autosave_keeps_answers_and_ignores_answers_that_do_not_belong(): void
    {
        $attempt = $this->startAttempt();
        $otherQuestion = Question::create(['course_id' => $this->course->id, 'type' => 'essay', 'text' => 'Bukan di kuis', 'points' => 1]);

        $this->actingAs($this->student)
            ->postJson($this->url("/attempts/{$attempt->id}"), ['answers' => [
                $this->mc->id => $this->option($this->tf, Question::TRUE_TEXT),   // option of another question
                $this->tf->id => $this->option($this->tf, Question::TRUE_TEXT),
                $this->essay->id => '  Normalisasi mengurangi redundansi.  ',
                $otherQuestion->id => 'masuk?',
            ]])
            ->assertOk()
            ->assertJsonStructure(['saved_at']);

        $answers = AttemptAnswer::where('attempt_id', $attempt->id)->get()->keyBy('question_id');
        $this->assertCount(2, $answers);
        $this->assertSame($this->option($this->tf, Question::TRUE_TEXT), $answers[$this->tf->id]->option_id);
        $this->assertSame('Normalisasi mengurangi redundansi.', $answers[$this->essay->id]->answer_text);

        // Saving again changes the answer instead of adding another row.
        $this->send($attempt, [$this->tf->id => $this->option($this->tf, Question::FALSE_TEXT)]);
        $this->assertSame(2, AttemptAnswer::where('attempt_id', $attempt->id)->count());
        $this->assertSame($this->option($this->tf, Question::FALSE_TEXT), AttemptAnswer::where('question_id', $this->tf->id)->value('option_id'));
    }

    public function test_handing_in_grades_multiple_choice_and_true_false_automatically(): void
    {
        $attempt = $this->startAttempt();

        $this->send($attempt, [
            $this->mc->id => $this->option($this->mc, 'SELECT'),
            $this->tf->id => $this->option($this->tf, Question::FALSE_TEXT),   // wrong
            $this->essay->id => 'Memecah tabel agar tidak redundan.',
        ], 'finish')->assertRedirect($this->url("/attempts/{$attempt->id}"));

        $attempt->refresh();
        $this->assertTrue($attempt->isFinished());
        $this->assertSame('2.00', $attempt->score);                          // 2 (mc) + 0 (tf), essay not graded yet
        $this->assertTrue($attempt->needsGrading());

        $points = AttemptAnswer::where('attempt_id', $attempt->id)->pluck('points_awarded', 'question_id');
        $this->assertSame('2.00', $points[$this->mc->id]);
        $this->assertSame('0.00', $points[$this->tf->id]);
        $this->assertNull($points[$this->essay->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'quiz.finished', 'subject_id' => $attempt->id, 'user_id' => $this->student->id]);
    }

    public function test_unanswered_questions_score_zero_and_an_empty_essay_needs_no_grading(): void
    {
        $attempt = $this->startAttempt();

        $this->send($attempt, [$this->tf->id => $this->option($this->tf, Question::TRUE_TEXT)], 'finish');

        $attempt->refresh();
        $this->assertSame('1.00', $attempt->score);
        $this->assertFalse($attempt->needsGrading());
        $this->assertSame(3, $attempt->answers()->count());                  // a row for every question
    }

    public function test_finished_attempt_can_no_longer_change(): void
    {
        $attempt = $this->startAttempt();
        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'INSERT')], 'finish');

        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'SELECT')]);

        $this->assertSame($this->option($this->mc, 'INSERT'), AttemptAnswer::where('question_id', $this->mc->id)->value('option_id'));
        $this->assertSame('0.00', $attempt->fresh()->score);
    }

    public function test_answers_sent_after_the_deadline_are_ignored_and_the_attempt_is_handed_in(): void
    {
        $attempt = $this->startAttempt();
        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'INSERT')]);

        // Within the grace period an answer still counts.
        $this->travel(20 * 60 + 10)->seconds();
        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'SELECT')]);
        $this->assertFalse($attempt->fresh()->isFinished());

        // After it, the attempt is handed in with what was saved.
        $this->travel(QuizAttempt::GRACE_SECONDS)->seconds();
        $this->actingAs($this->student)
            ->postJson($this->url("/attempts/{$attempt->id}"), ['answers' => [$this->tf->id => $this->option($this->tf, Question::TRUE_TEXT)]])
            ->assertJson(['finished' => true]);

        $attempt->refresh();
        $this->assertTrue($attempt->isFinished());
        $this->assertSame('2.00', $attempt->score);                          // SELECT counted, the late TF answer did not
        $this->assertSame($attempt->started_at->copy()->addMinutes(20)->toDateTimeString(), $attempt->finished_at->toDateTimeString());
    }

    public function test_closing_time_cuts_the_time_limit_short(): void
    {
        $this->quiz->update(['close_at' => now()->addMinutes(5)]);
        $attempt = $this->startAttempt();

        $this->assertSame(5 * 60, $attempt->fresh()->secondsLeft());
    }

    public function test_overdue_attempt_is_handed_in_when_the_student_comes_back(): void
    {
        $attempt = $this->startAttempt();
        $this->send($attempt, [$this->tf->id => $this->option($this->tf, Question::TRUE_TEXT)]);

        $this->travel(2)->hours();
        $this->actingAs($this->student)->get($this->url())->assertOk()->assertSee(__('Start another attempt'));

        $this->assertTrue($attempt->fresh()->isFinished());
        $this->assertSame('1.00', $attempt->fresh()->score);
    }

    public function test_classmates_cannot_open_my_attempt_but_the_lecturer_can(): void
    {
        $attempt = $this->startAttempt();
        $this->send($attempt, [$this->essay->id => 'Jawaban rahasia saya'], 'finish');

        $this->actingAs($this->classmate)->get($this->url("/attempts/{$attempt->id}"))->assertForbidden();
        $this->send($attempt, [], 'save', $this->classmate)->assertForbidden();

        $this->actingAs($this->lecturer)->get($this->url("/attempts/{$attempt->id}"))
            ->assertOk()->assertSee('Jawaban rahasia saya')->assertSee($this->student->name);
    }

    public function test_right_answers_are_shown_to_students_only_after_the_quiz_closes(): void
    {
        $attempt = $this->startAttempt();
        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'INSERT')], 'finish');

        // The right option is highlighted green only once it is revealed.
        $this->actingAs($this->student)->get($this->url("/attempts/{$attempt->id}"))
            ->assertOk()->assertSee('0 / 8')->assertDontSee('border-ios-green');   // INSERT is wrong

        $this->quiz->update(['close_at' => now()->subMinute()]);
        $this->actingAs($this->student)->get($this->url("/attempts/{$attempt->id}"))
            ->assertOk()->assertSee('border-ios-green');
    }

    public function test_shuffled_order_differs_per_attempt_but_stays_the_same_for_one_attempt(): void
    {
        $service = app(QuizAttemptService::class);
        $this->quiz->update(['shuffle' => true]);
        foreach (range(1, 7) as $n) {
            $this->question('essay', "Soal tambahan $n", 1);
        }

        $a = $this->startAttempt()->setRelation('quiz', $this->quiz->fresh());
        $b = $this->startAttempt($this->classmate)->setRelation('quiz', $this->quiz->fresh());

        $orderA = $service->questionsFor($a)->pluck('id')->all();
        $this->assertSame($orderA, $service->questionsFor($a)->pluck('id')->all());
        $this->assertNotSame($orderA, $service->questionsFor($b)->pluck('id')->all());
        $this->assertEqualsCanonicalizing($this->quiz->questions()->pluck('questions.id')->all(), $orderA);
    }

    public function test_shuffle_also_mixes_multiple_choice_options_but_keeps_true_false_order(): void
    {
        $service = app(QuizAttemptService::class);
        $this->quiz->update(['shuffle' => true]);
        $many = $this->question('mc', 'Pilih satu', 1, collect(range('A', 'F'))->map(fn ($l) => [$l, $l === 'A'])->all());

        $third = User::factory()->create();
        $this->course->members()->attach($third->id, ['role_in_course' => 'student', 'enrolled_at' => now()]);

        $orders = collect([$this->student, $this->classmate, $third])
            ->map(function (User $user) use ($service, $many) {
                $attempt = $this->startAttempt($user)->setRelation('quiz', $this->quiz->fresh());
                $questions = $service->questionsFor($attempt)->keyBy('id');
                $this->assertSame([Question::TRUE_TEXT, Question::FALSE_TEXT], $questions[$this->tf->id]->options->pluck('text')->all());
                $this->assertSame(
                    $questions[$many->id]->options->pluck('text')->all(),
                    $service->questionsFor($attempt)->keyBy('id')[$many->id]->options->pluck('text')->all(),
                );

                return $questions[$many->id]->options->pluck('text')->implode('');
            });

        $this->assertGreaterThan(1, $orders->unique()->count());
    }

    public function test_lecturer_previews_the_quiz_without_starting_an_attempt(): void
    {
        $this->actingAs($this->lecturer)->get($this->url('/attempts/preview'))
            ->assertOk()
            ->assertSee('Perintah untuk mengambil data?')
            ->assertSee(__('Preview: this is what students see. Nothing you choose is saved.'))
            ->assertDontSee(__('Hand in'));

        $this->actingAs($this->student)->get($this->url('/attempts/preview'))->assertForbidden();
        $this->assertSame(0, QuizAttempt::count());
        $this->actingAs($this->lecturer)->get($this->url())->assertSee($this->url('/attempts/preview'));
    }

    public function test_attempt_of_another_quiz_is_not_found(): void
    {
        $other = Quiz::create(['section_id' => $this->quiz->section_id, 'title' => 'Kuis Lain', 'max_attempts' => 1]);
        $attempt = QuizAttempt::create(['quiz_id' => $other->id, 'user_id' => $this->student->id, 'started_at' => now()]);

        $this->actingAs($this->student)->get($this->url("/attempts/{$attempt->id}"))->assertNotFound();
    }

    public function test_quiz_page_and_course_page_show_the_students_progress(): void
    {
        $attempt = $this->startAttempt();
        $this->actingAs($this->student)->get($this->url())->assertSee(__('Continue attempt'));

        $this->send($attempt, [$this->mc->id => $this->option($this->mc, 'SELECT')], 'finish');

        $this->actingAs($this->student)->get($this->url())
            ->assertSee(__('Attempts used: :used of :max', ['used' => 1, 'max' => 2]))
            ->assertSee('2 / 8');
        $this->actingAs($this->student)->get("/courses/{$this->course->id}")->assertSee(__('Done'));
        $this->actingAs($this->classmate)->get("/courses/{$this->course->id}")->assertDontSee(__('Done'));
    }
}
