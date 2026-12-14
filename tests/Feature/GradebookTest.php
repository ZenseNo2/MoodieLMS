<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use App\Services\GradebookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gradebook (FR-22), CSV export (FR-23) and students' own grades (FR-24). */
class GradebookTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $ani;

    private User $budi;

    private Course $course;

    private Assignment $tugas;      // max 100, in week 2

    private Assignment $laporan;    // max 50, in week 1

    private Quiz $kuis;             // 10 points, in week 1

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

        $week1 = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $week2 = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 2', 'position' => 1]);
        $this->tugas = Assignment::create(['section_id' => $week2->id, 'title' => 'Tugas Besar', 'max_score' => 100]);
        $this->laporan = Assignment::create(['section_id' => $week1->id, 'title' => 'Laporan Praktikum', 'max_score' => 50]);
        $this->kuis = Quiz::create(['section_id' => $week1->id, 'title' => 'Kuis SQL', 'max_attempts' => 2]);
        $question = Question::create(['course_id' => $this->course->id, 'type' => 'essay', 'text' => 'Jelaskan', 'points' => 10]);
        $this->kuis->questions()->attach($question->id, ['position' => 0]);

        // Ani: graded assignment with feedback, late; two quiz attempts (best 8); report not handed in
        Submission::create(['assignment_id' => $this->tugas->id, 'user_id' => $this->ani->id, 'text' => 'x', 'submitted_at' => now(),
            'is_late' => true, 'score' => 85, 'feedback' => 'Bagus, rapikan diagram.', 'graded_at' => now(), 'graded_by' => $this->lecturer->id]);
        $this->attempt($this->ani, 6, $question);
        $this->attempt($this->ani, 8, $question);

        // Budi: report handed in but not graded; quiz attempt whose essay still waits for the lecturer
        Submission::create(['assignment_id' => $this->laporan->id, 'user_id' => $this->budi->id, 'text' => 'y', 'submitted_at' => now()]);
        $this->attempt($this->budi, 0, $question, pending: true);
    }

    private function attempt(User $student, float $score, Question $question, bool $pending = false): QuizAttempt
    {
        $attempt = QuizAttempt::create(['quiz_id' => $this->kuis->id, 'user_id' => $student->id,
            'started_at' => now()->subHour(), 'finished_at' => now(), 'score' => $score]);
        AttemptAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $question->id,
            'answer_text' => 'jawaban', 'points_awarded' => $pending ? null : $score]);

        return $attempt;
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/grades".$path;
    }

    public function test_items_follow_the_course_order_and_totals_add_up(): void
    {
        $service = app(GradebookService::class);
        $items = $service->items($this->course);

        $this->assertSame(['Laporan Praktikum', 'Kuis SQL', 'Tugas Besar'], $items->pluck('title')->all());
        $this->assertSame(160.0, $service->maxTotal($items));

        $grades = $service->grades($items, collect([$this->ani->id, $this->budi->id]));
        $ani = $grades[$this->ani->id];
        $this->assertSame(93.0, $ani['total']);                                   // 85 + best quiz 8
        $this->assertSame(8.0, $ani['cells']['q'.$this->kuis->id]->score);
        $this->assertSame(GradebookService::STATUS_MISSING, $ani['cells']['a'.$this->laporan->id]->status);
        $this->assertTrue($ani['cells']['a'.$this->tugas->id]->late);

        $budi = $grades[$this->budi->id];
        $this->assertSame(GradebookService::STATUS_SUBMITTED, $budi['cells']['a'.$this->laporan->id]->status);
        $this->assertSame(GradebookService::STATUS_PENDING, $budi['cells']['q'.$this->kuis->id]->status);
        $this->assertSame(0.0, $budi['total']);
        $this->assertSame(58.1, GradebookService::percent(93, 160));
    }

    public function test_lecturer_sees_every_student_and_every_item(): void
    {
        $this->actingAs($this->lecturer)->get($this->url())
            ->assertOk()
            ->assertSeeInOrder(['Laporan Praktikum', 'Kuis SQL', 'Tugas Besar'])
            ->assertSeeInOrder(['Ani Lestari', 'Budi Santoso'])
            ->assertSee('85')
            ->assertSee('93')
            ->assertSee('58.1%')
            ->assertSee('0*', false)                                              // Budi's quiz still to grade
            ->assertSee($this->url('/export'));

        $this->actingAs(User::factory()->admin()->create())->get($this->url())->assertOk()->assertSee('Budi Santoso');
    }

    public function test_student_sees_only_their_own_grades_and_feedback(): void
    {
        $this->actingAs($this->ani)->get($this->url())
            ->assertOk()
            ->assertSee(__('My grades'))
            ->assertSee('93 / 160')
            ->assertSee('85 / 100')
            ->assertSee('8 / 10')
            ->assertSee('Bagus, rapikan diagram.')
            ->assertDontSee('Budi Santoso')
            ->assertDontSee($this->url('/export'));

        $this->actingAs($this->budi)->get($this->url())
            ->assertOk()
            ->assertSee(__('Written answers still to grade'))
            ->assertDontSee('Bagus, rapikan diagram.');
    }

    public function test_outsiders_and_students_cannot_export(): void
    {
        $this->actingAs(User::factory()->create())->get($this->url())->assertForbidden();
        $this->actingAs($this->ani)->get($this->url('/export'))->assertForbidden();
        $this->actingAs(User::factory()->lecturer()->create())->get($this->url('/export'))->assertForbidden();
    }

    public function test_lecturer_exports_grades_as_csv(): void
    {
        $this->ani->update(['name' => '=HYPERLINK("http://evil")']);             // must not run as a formula in Excel

        $response = $this->actingAs($this->lecturer)->get($this->url('/export'))->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('.csv', $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

        $this->assertSame(['NRP', __('Name'), 'Laporan Praktikum (50)', 'Kuis SQL (10)', 'Tugas Besar (100)', __('Total').' (160)', '%'], $rows[0]);
        $byName = collect(array_slice($rows, 1))->keyBy(1);
        $this->assertCount(2, $byName);
        $this->assertSame(['', '0', '', '0', '0'], array_slice($byName['Budi Santoso'], 2));
        $this->assertArrayHasKey("'=HYPERLINK(\"http://evil\")", $byName->all());          // escaped, not a formula
        $this->assertSame(['', '8', '85', '93', '58.1'], array_slice($byName["'=HYPERLINK(\"http://evil\")"], 2));
    }

    public function test_gradebook_shows_25_students_per_page(): void
    {
        foreach (range(1, 26) as $n) {
            $this->course->members()->attach(User::factory()->create(['name' => sprintf('Zz Siswa %02d', $n)])->id,
                ['role_in_course' => Enrollment::ROLE_STUDENT, 'enrolled_at' => now()]);
        }

        $this->actingAs($this->lecturer)->get($this->url())->assertSee('Zz Siswa 23')->assertDontSee('Zz Siswa 24');
        $this->actingAs($this->lecturer)->get($this->url('?page=2'))->assertSee('Zz Siswa 24')->assertSee('Zz Siswa 26');
    }

    public function test_course_page_links_the_right_grades_page(): void
    {
        $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}")->assertSee(__('Gradebook'))->assertSee($this->url());
        $this->actingAs($this->ani)->get("/courses/{$this->course->id}")->assertSee(__('My grades'))->assertSee($this->url());
    }
}
