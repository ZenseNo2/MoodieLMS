<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Quiz settings and picking questions from the bank (FR-17). */
class QuizTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private Course $course;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create();
        $this->section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/quizzes".$path;
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'section_id' => $this->section->id,
            'title' => 'Kuis 1: SQL',
            'description' => 'Kerjakan sendiri.',
            'open_at' => '2026-12-20T08:00',
            'close_at' => '2026-12-20T10:00',
            'time_limit_min' => 30,
            'max_attempts' => 2,
            'shuffle' => '1',
        ], $overrides);
    }

    private function makeQuiz(array $attributes = []): Quiz
    {
        return Quiz::create(array_merge(['section_id' => $this->section->id, 'title' => 'Kuis Lama', 'max_attempts' => 1], $attributes));
    }

    private function makeQuestion(string $text, string $type = 'essay', float $points = 1, ?Course $course = null): Question
    {
        return Question::create(['course_id' => ($course ?? $this->course)->id, 'type' => $type, 'text' => $text, 'points' => $points]);
    }

    public function test_lecturer_creates_a_quiz_and_students_are_notified(): void
    {
        Notification::fake();

        $response = $this->actingAs($this->lecturer)->post($this->url(), $this->validForm());

        $quiz = Quiz::firstOrFail();
        $response->assertRedirect($this->url("/{$quiz->id}/questions"));
        $this->assertSame('Kuis 1: SQL', $quiz->title);
        $this->assertSame('2026-12-20 01:00:00', $quiz->open_at->utc()->format('Y-m-d H:i:s'));   // WIB → UTC
        $this->assertSame('2026-12-20 03:00:00', $quiz->close_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(30, $quiz->time_limit_min);
        $this->assertSame(2, $quiz->max_attempts);
        $this->assertTrue($quiz->shuffle);

        Notification::assertSentTo($this->student, CourseActivityNotification::class,
            fn ($n) => $n->kind === 'quiz' && str_ends_with($n->url, '/quizzes/'.$quiz->id));
        Notification::assertNotSentTo($this->lecturer, CourseActivityNotification::class);
    }

    public function test_optional_settings_can_be_left_empty(): void
    {
        $this->actingAs($this->lecturer)
            ->post($this->url(), $this->validForm(['open_at' => '', 'close_at' => '', 'time_limit_min' => '', 'shuffle' => '0']))
            ->assertSessionHasNoErrors();

        $quiz = Quiz::firstOrFail();
        $this->assertNull($quiz->close_at);
        $this->assertNull($quiz->time_limit_min);
        $this->assertFalse($quiz->shuffle);
        $this->assertTrue($quiz->isAvailable());
    }

    public function test_settings_are_validated(): void
    {
        $other = Section::create(['course_id' => Course::factory()->create()->id, 'title' => 'Lain', 'position' => 0]);

        $this->actingAs($this->lecturer)->post($this->url(), $this->validForm([
            'section_id' => $other->id,
            'title' => '',
            'close_at' => '2026-12-20T07:00',        // before open_at
            'time_limit_min' => 0,
            'max_attempts' => 11,
        ]))->assertSessionHasErrors(['section_id', 'title', 'close_at', 'time_limit_min', 'max_attempts']);

        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_only_course_lecturers_and_admins_manage_quizzes(): void
    {
        $quiz = $this->makeQuiz();
        $question = $this->makeQuestion('Soal');

        foreach ([$this->student, User::factory()->create(), User::factory()->lecturer()->create()] as $user) {
            $this->actingAs($user)->get($this->url('/create'))->assertForbidden();
            $this->actingAs($user)->post($this->url(), $this->validForm())->assertForbidden();
            $this->actingAs($user)->get($this->url("/{$quiz->id}/edit"))->assertForbidden();
            $this->actingAs($user)->put($this->url("/{$quiz->id}"), $this->validForm())->assertForbidden();
            $this->actingAs($user)->delete($this->url("/{$quiz->id}"))->assertForbidden();
            $this->actingAs($user)->get($this->url("/{$quiz->id}/questions"))->assertForbidden();
            $this->actingAs($user)->post($this->url("/{$quiz->id}/questions"), ['question_ids' => [$question->id]])->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get($this->url("/{$quiz->id}/questions"))->assertOk();
        $this->assertSame(0, $quiz->questions()->count());
    }

    public function test_students_see_quiz_details_but_not_the_questions_or_answers(): void
    {
        $quiz = $this->makeQuiz(['description' => 'Bacalah petunjuk.']);
        $question = $this->makeQuestion('Apa kepanjangan SQL?', 'mc', 2);
        $question->options()->createMany([['text' => 'Structured Query Language', 'is_correct' => true], ['text' => 'Simple Query', 'is_correct' => false]]);
        $quiz->questions()->attach($question->id, ['position' => 0]);

        $this->actingAs($this->student)->get($this->url("/{$quiz->id}"))
            ->assertOk()
            ->assertSee('Kuis Lama')
            ->assertSee('Bacalah petunjuk.')
            ->assertDontSee('Apa kepanjangan SQL?')
            ->assertDontSee('Structured Query Language');

        $this->actingAs($this->lecturer)->get($this->url("/{$quiz->id}"))
            ->assertOk()
            ->assertSee('Apa kepanjangan SQL?')
            ->assertSee('Structured Query Language');

        $this->actingAs(User::factory()->create())->get($this->url("/{$quiz->id}"))->assertForbidden();
    }

    public function test_lecturer_adds_questions_from_this_course_bank_only(): void
    {
        $quiz = $this->makeQuiz();
        $first = $this->makeQuestion('Soal pertama', points: 2);
        $second = $this->makeQuestion('Soal kedua', points: 3);
        $foreign = $this->makeQuestion('Soal kelas lain', course: Course::factory()->create());

        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions"), ['question_ids' => [$foreign->id]])
            ->assertSessionHasErrors('question_ids.0');

        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions"), ['question_ids' => [$first->id, $second->id, $first->id]])
            ->assertSessionHasNoErrors();
        // Adding one again does not duplicate it.
        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions"), ['question_ids' => [$second->id]]);

        $this->assertSame([$first->id, $second->id], $quiz->questions()->pluck('questions.id')->all());
        $this->assertSame(5.0, $quiz->totalPoints());

        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions"), [])->assertSessionHasErrors('question_ids');
    }

    public function test_lecturer_reorders_and_removes_questions(): void
    {
        $quiz = $this->makeQuiz();
        [$a, $b, $c] = [$this->makeQuestion('A'), $this->makeQuestion('B'), $this->makeQuestion('C')];
        $quiz->questions()->attach([$a->id => ['position' => 0], $b->id => ['position' => 1], $c->id => ['position' => 2]]);

        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions/{$c->id}/move"), ['direction' => 'up']);
        $this->assertSame([$a->id, $c->id, $b->id], $quiz->questions()->pluck('questions.id')->all());

        // Moving the first one up changes nothing.
        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions/{$a->id}/move"), ['direction' => 'up']);
        $this->assertSame([$a->id, $c->id, $b->id], $quiz->questions()->pluck('questions.id')->all());

        $this->actingAs($this->lecturer)->delete($this->url("/{$quiz->id}/questions/{$a->id}"));
        $this->assertSame([$c->id, $b->id], $quiz->questions()->pluck('questions.id')->all());
        $this->assertDatabaseHas('questions', ['id' => $a->id]);             // still in the bank

        // A question that is not in this quiz is not found.
        $this->actingAs($this->lecturer)->delete($this->url("/{$quiz->id}/questions/{$a->id}"))->assertNotFound();
    }

    public function test_questions_are_frozen_once_a_student_has_started(): void
    {
        $quiz = $this->makeQuiz();
        $kept = $this->makeQuestion('Tetap');
        $new = $this->makeQuestion('Baru');
        $quiz->questions()->attach($kept->id, ['position' => 0]);
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now()]);

        $this->actingAs($this->lecturer)->post($this->url("/{$quiz->id}/questions"), ['question_ids' => [$new->id]])->assertSessionHas('error');
        $this->actingAs($this->lecturer)->delete($this->url("/{$quiz->id}/questions/{$kept->id}"))->assertSessionHas('error');
        $this->assertSame([$kept->id], $quiz->questions()->pluck('questions.id')->all());

        // Settings such as the closing time can still change.
        $this->actingAs($this->lecturer)->put($this->url("/{$quiz->id}"), $this->validForm(['title' => 'Kuis Diperpanjang']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Kuis Diperpanjang', $quiz->fresh()->title);
    }

    public function test_lecturer_deletes_a_quiz(): void
    {
        $quiz = $this->makeQuiz();
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now()]);

        $this->actingAs($this->lecturer)->delete($this->url("/{$quiz->id}"))->assertRedirect("/courses/{$this->course->id}");

        $this->assertDatabaseMissing('quizzes', ['id' => $quiz->id]);
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_quiz_of_another_course_is_not_found(): void
    {
        $otherSection = Section::create(['course_id' => Course::factory()->create()->id, 'title' => 'Lain', 'position' => 0]);
        $foreign = Quiz::create(['section_id' => $otherSection->id, 'title' => 'Rahasia', 'max_attempts' => 1]);

        $this->actingAs($this->lecturer)->get($this->url("/{$foreign->id}"))->assertNotFound();
        $this->actingAs($this->lecturer)->get($this->url("/{$foreign->id}/questions"))->assertNotFound();
    }

    public function test_course_page_lists_quizzes_and_lecturers_get_the_add_link(): void
    {
        $this->makeQuiz(['title' => 'Kuis Normalisasi', 'close_at' => now()->addDay()]);
        $addLink = $this->url('/create?section='.$this->section->id);

        $this->actingAs($this->student)->get("/courses/{$this->course->id}")
            ->assertOk()->assertSee('Kuis Normalisasi')->assertDontSee($addLink);
        $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}")
            ->assertOk()->assertSee('Kuis Normalisasi')->assertSee($addLink);
    }

    public function test_availability_helpers(): void
    {
        $this->assertFalse($this->makeQuiz(['open_at' => now()->addHour()])->isAvailable());
        $this->assertFalse($this->makeQuiz(['close_at' => now()->subMinute()])->isAvailable());
        $this->assertTrue($this->makeQuiz(['open_at' => now()->subHour(), 'close_at' => now()->addHour()])->isAvailable());
    }
}
