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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The course question bank (FR-17). */
class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create();
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/questions".$path;
    }

    private function multipleChoice(array $overrides = []): array
    {
        return array_merge([
            'type' => 'mc',
            'text' => 'Perintah SQL untuk mengambil data?',
            'points' => 2,
            'options' => ['INSERT', '', 'SELECT', 'DELETE', '', ''],
            'correct' => 2,
        ], $overrides);
    }

    private function makeQuestion(string $type = 'mc'): Question
    {
        $question = Question::create(['course_id' => $this->course->id, 'type' => $type, 'text' => 'Soal lama', 'points' => 1]);
        if ($type === 'mc') {
            $question->options()->createMany([['text' => 'A', 'is_correct' => true], ['text' => 'B', 'is_correct' => false]]);
        }

        return $question;
    }

    private function answer(Question $question): void
    {
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $quiz = Quiz::create(['section_id' => $section->id, 'title' => 'Kuis 1']);
        $quiz->questions()->attach($question->id, ['position' => 0]);
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now()]);
        AttemptAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $question->id, 'option_id' => $question->options->first()?->id]);
    }

    public function test_lecturer_adds_a_multiple_choice_question(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice())
            ->assertRedirect($this->url())
            ->assertSessionHasNoErrors();

        $question = Question::with('options')->firstOrFail();
        $this->assertSame($this->course->id, $question->course_id);
        $this->assertSame('2.00', $question->points);
        $this->assertSame(['INSERT', 'SELECT', 'DELETE'], $question->options->pluck('text')->all());   // empty rows skipped
        $this->assertSame('SELECT', $question->options->firstWhere('is_correct', true)->text);
        $this->assertDatabaseHas('activity_logs', ['action' => 'question.created', 'subject_id' => $question->id]);
    }

    public function test_true_false_question_gets_two_options(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), ['type' => 'tf', 'text' => 'PHP adalah bahasa kompilasi.', 'points' => 1, 'tf_answer' => 'false'])
            ->assertSessionHasNoErrors();

        $options = Question::firstOrFail()->options;
        $this->assertSame([Question::TRUE_TEXT, Question::FALSE_TEXT], $options->pluck('text')->all());
        $this->assertSame(Question::FALSE_TEXT, $options->firstWhere('is_correct', true)->text);
    }

    public function test_short_answer_and_essay_have_no_options(): void
    {
        foreach (['short', 'essay'] as $type) {
            $this->actingAs($this->lecturer)
                ->post($this->url(), ['type' => $type, 'text' => 'Jelaskan normalisasi.', 'points' => 5, 'options' => ['ignored'], 'correct' => 0])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Question::count());
        $this->assertDatabaseCount('question_options', 0);
    }

    public function test_save_and_add_another_returns_to_the_form(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice(['add_another' => 1]))
            ->assertRedirect($this->url('/create?type=mc'));
    }

    public function test_answers_are_validated(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice(['options' => ['Hanya satu', '', '']]))
            ->assertSessionHasErrors('options');
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice(['correct' => 1]))   // row 1 is empty
            ->assertSessionHasErrors('correct');
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice(['correct' => null]))
            ->assertSessionHasErrors('correct');
        $this->actingAs($this->lecturer)->post($this->url(), ['type' => 'tf', 'text' => 'Benar?', 'points' => 1])
            ->assertSessionHasErrors('tf_answer');
        $this->actingAs($this->lecturer)->post($this->url(), $this->multipleChoice(['type' => 'matching', 'text' => '', 'points' => 0]))
            ->assertSessionHasErrors(['type', 'text', 'points']);

        $this->assertDatabaseCount('questions', 0);
    }

    public function test_only_course_lecturers_and_admins_use_the_bank(): void
    {
        $question = $this->makeQuestion();
        $otherLecturer = User::factory()->lecturer()->create();

        foreach ([$this->student, User::factory()->create(), $otherLecturer] as $user) {
            $this->actingAs($user)->get($this->url())->assertForbidden();
            $this->actingAs($user)->post($this->url(), $this->multipleChoice())->assertForbidden();
            $this->actingAs($user)->get($this->url("/{$question->id}/edit"))->assertForbidden();
            $this->actingAs($user)->delete($this->url("/{$question->id}"))->assertForbidden();
            $this->actingAs($user)->post($this->url("/{$question->id}/duplicate"))->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get($this->url())->assertOk();
        $this->assertSame(1, Question::count());
    }

    public function test_list_shows_this_course_only_and_filters_by_type(): void
    {
        $this->makeQuestion('mc')->update(['text' => 'Soal pilihan ganda']);
        $this->makeQuestion('essay')->update(['text' => 'Soal esai']);
        Question::create(['course_id' => Course::factory()->create()->id, 'type' => 'mc', 'text' => 'Soal kelas lain', 'points' => 1]);

        $this->actingAs($this->lecturer)->get($this->url())
            ->assertOk()->assertSee('Soal pilihan ganda')->assertSee('Soal esai')->assertDontSee('Soal kelas lain');

        $this->actingAs($this->lecturer)->get($this->url('?type=essay'))
            ->assertOk()->assertSee('Soal esai')->assertDontSee('Soal pilihan ganda');

        $this->actingAs($this->lecturer)->get($this->url('?q=esai'))
            ->assertOk()->assertSee('Soal esai')->assertDontSee('Soal pilihan ganda');
    }

    public function test_lecturer_edits_a_question_and_can_change_its_type(): void
    {
        $question = $this->makeQuestion('mc');

        $this->actingAs($this->lecturer)->get($this->url("/{$question->id}/edit"))->assertOk()->assertSee('Soal lama');

        $this->actingAs($this->lecturer)
            ->put($this->url("/{$question->id}"), ['type' => 'tf', 'text' => 'Soal baru', 'points' => 3, 'tf_answer' => 'true'])
            ->assertRedirect($this->url());

        $question->refresh()->load('options');
        $this->assertSame('tf', $question->type);
        $this->assertSame('Soal baru', $question->text);
        $this->assertSame([Question::TRUE_TEXT, Question::FALSE_TEXT], $question->options->pluck('text')->all());
    }

    public function test_answered_question_is_locked_but_can_be_duplicated(): void
    {
        $question = $this->makeQuestion('mc');
        $this->answer($question);

        $this->actingAs($this->lecturer)->get($this->url("/{$question->id}/edit"))->assertRedirect($this->url());
        $this->actingAs($this->lecturer)->put($this->url("/{$question->id}"), $this->multipleChoice())->assertSessionHas('error');
        $this->actingAs($this->lecturer)->delete($this->url("/{$question->id}"))->assertSessionHas('error');
        $this->assertSame('Soal lama', $question->fresh()->text);

        $response = $this->actingAs($this->lecturer)->post($this->url("/{$question->id}/duplicate"));

        $copy = Question::latest('id')->firstOrFail();
        $this->assertNotSame($question->id, $copy->id);
        $response->assertRedirect($this->url("/{$copy->id}/edit"));
        $this->assertSame('Soal lama', $copy->text);
        $this->assertSame(['A', 'B'], $copy->options->pluck('text')->all());
        $this->assertFalse($copy->isLocked());
    }

    public function test_lecturer_deletes_an_unanswered_question_and_it_leaves_quizzes(): void
    {
        $question = $this->makeQuestion('mc');
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $quiz = Quiz::create(['section_id' => $section->id, 'title' => 'Kuis 1']);
        $quiz->questions()->attach($question->id, ['position' => 0]);

        $this->actingAs($this->lecturer)->from($this->url())->delete($this->url("/{$question->id}"))->assertRedirect($this->url());

        $this->assertDatabaseMissing('questions', ['id' => $question->id]);
        $this->assertDatabaseCount('question_options', 0);
        $this->assertSame(0, $quiz->questions()->count());
    }

    public function test_question_of_another_course_is_not_found(): void
    {
        $foreign = Question::create(['course_id' => Course::factory()->create()->id, 'type' => 'essay', 'text' => 'Rahasia', 'points' => 1]);

        $this->actingAs($this->lecturer)->get($this->url("/{$foreign->id}/edit"))->assertNotFound();
        $this->actingAs($this->lecturer)->delete($this->url("/{$foreign->id}"))->assertNotFound();
        $this->actingAs($this->lecturer)->post($this->url("/{$foreign->id}/duplicate"))->assertNotFound();
    }

    public function test_course_page_links_the_bank_for_lecturers_only(): void
    {
        $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}")->assertSee($this->url());
        $this->actingAs($this->student)->get("/courses/{$this->course->id}")->assertDontSee($this->url());
    }
}
