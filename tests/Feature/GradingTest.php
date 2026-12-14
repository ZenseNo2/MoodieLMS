<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use App\Support\Score;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/** Lecturers grade assignment submissions with score and feedback (FR-16). */
class GradingTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $ani;

    private User $budi;

    private User $citra;

    private Course $course;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->ani = User::factory()->create(['name' => 'Ani Lestari']);
        $this->budi = User::factory()->create(['name' => 'Budi Santoso']);
        $this->citra = User::factory()->create(['name' => 'Citra Dewi']);
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->ani)
            ->withMember($this->budi)
            ->withMember($this->citra)
            ->create();
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $this->assignment = Assignment::create(['section_id' => $section->id, 'title' => 'Tugas ERD', 'max_score' => 100]);
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/assignments/{$this->assignment->id}".$path;
    }

    private function submissionBy(User $student, array $attributes = []): Submission
    {
        return Submission::create(array_merge([
            'assignment_id' => $this->assignment->id,
            'user_id' => $student->id,
            'text' => 'Jawaban '.$student->name,
            'submitted_at' => now(),
        ], $attributes));
    }

    private function grade(Submission $submission, array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->lecturer)->put($this->url("/submissions/{$submission->id}/grade"), $data);
    }

    public function test_lecturer_sees_every_student_including_those_who_did_not_submit(): void
    {
        $this->submissionBy($this->ani, ['is_late' => true]);
        $this->submissionBy($this->budi, ['score' => 80, 'graded_at' => now(), 'graded_by' => $this->lecturer->id]);

        $this->actingAs($this->lecturer)->get($this->url('/submissions'))
            ->assertOk()
            ->assertSeeInOrder(['Ani Lestari', 'Budi Santoso', 'Citra Dewi'])
            ->assertSee(__('Late'))
            ->assertSee('80 / 100')
            ->assertSee(__('Not submitted'));
    }

    public function test_list_can_be_filtered(): void
    {
        $this->submissionBy($this->ani);
        $this->submissionBy($this->budi, ['score' => 80, 'graded_at' => now()]);

        $this->actingAs($this->lecturer)->get($this->url('/submissions?filter=ungraded'))
            ->assertOk()->assertSee('Ani Lestari')->assertDontSee('Budi Santoso')->assertDontSee('Citra Dewi');

        $this->actingAs($this->lecturer)->get($this->url('/submissions?filter=missing'))
            ->assertOk()->assertSee('Citra Dewi')->assertDontSee('Ani Lestari')->assertDontSee('Budi Santoso');
    }

    public function test_lecturer_grades_a_submission_and_the_student_is_notified(): void
    {
        Notification::fake();
        $ani = $this->submissionBy($this->ani);
        $budi = $this->submissionBy($this->budi);

        $this->actingAs($this->lecturer)->get($this->url("/submissions/{$ani->id}"))->assertOk()->assertSee('Jawaban Ani Lestari');

        // After saving, the next ungraded submission opens.
        $this->grade($ani, ['score' => '87.5', 'feedback' => '  ERD rapi, relasi kurang satu.  '])
            ->assertRedirect($this->url("/submissions/{$budi->id}"));

        $ani->refresh();
        $this->assertSame('87.50', $ani->score);
        $this->assertSame('ERD rapi, relasi kurang satu.', $ani->feedback);
        $this->assertSame($this->lecturer->id, $ani->graded_by);
        $this->assertNotNull($ani->graded_at);

        Notification::assertSentTo($this->ani, CourseActivityNotification::class, fn ($n) => $n->kind === 'grade');
        Notification::assertNotSentTo($this->budi, CourseActivityNotification::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'submission.graded', 'subject_id' => $ani->id]);

        // The last one goes back to the list.
        $this->grade($budi, ['score' => 70])->assertRedirect($this->url('/submissions'));
    }

    public function test_saving_the_same_grade_again_does_not_notify_twice(): void
    {
        Notification::fake();
        $submission = $this->submissionBy($this->ani);

        $this->grade($submission, ['score' => 90, 'feedback' => 'Bagus']);
        $this->grade($submission, ['score' => '90.00', 'feedback' => 'Bagus']);
        Notification::assertSentToTimes($this->ani, CourseActivityNotification::class, 1);

        $this->grade($submission, ['score' => 95, 'feedback' => 'Bagus']);
        Notification::assertSentToTimes($this->ani, CourseActivityNotification::class, 2);
    }

    public function test_score_is_validated(): void
    {
        $submission = $this->submissionBy($this->ani);

        foreach (['', '-1', '101', 'abc', '10.555'] as $bad) {
            $this->grade($submission, ['score' => $bad])->assertSessionHasErrors('score');
        }
        $this->assertNull($submission->fresh()->graded_at);

        $this->grade($submission, ['score' => '100'])->assertSessionHasNoErrors();
    }

    public function test_only_lecturers_of_the_course_and_admins_grade(): void
    {
        $submission = $this->submissionBy($this->ani);
        $otherLecturer = User::factory()->lecturer()->create();

        foreach ([$this->ani, $this->budi, $otherLecturer] as $user) {
            $this->actingAs($user)->get($this->url('/submissions'))->assertForbidden();
            $this->actingAs($user)->get($this->url("/submissions/{$submission->id}"))->assertForbidden();
            $this->grade($submission, ['score' => 100], $user)->assertForbidden();
        }
        $this->assertNull($submission->fresh()->score);

        $this->grade($submission, ['score' => 60], User::factory()->admin()->create())->assertRedirect();
        $this->assertSame('60.00', $submission->fresh()->score);
    }

    public function test_submission_of_another_assignment_is_not_found(): void
    {
        $other = Assignment::create(['section_id' => $this->assignment->section_id, 'title' => 'Tugas Lain', 'max_score' => 10]);
        $foreign = Submission::create(['assignment_id' => $other->id, 'user_id' => $this->ani->id, 'text' => 'x', 'submitted_at' => now()]);

        $this->actingAs($this->lecturer)->get($this->url("/submissions/{$foreign->id}"))->assertNotFound();
        $this->grade($foreign, ['score' => 5])->assertNotFound();
    }

    public function test_student_sees_their_grade_and_feedback_only(): void
    {
        $this->submissionBy($this->ani, ['score' => 87.5, 'feedback' => 'Relasi kurang satu.', 'graded_at' => now(), 'graded_by' => $this->lecturer->id]);
        $this->submissionBy($this->budi, ['score' => 42, 'feedback' => 'Perbaiki normalisasi.', 'graded_at' => now(), 'graded_by' => $this->lecturer->id]);

        $this->actingAs($this->ani)->get($this->url())
            ->assertOk()
            ->assertSee('87.5 / 100')
            ->assertSee('Relasi kurang satu.')
            ->assertDontSee('Perbaiki normalisasi.')
            ->assertDontSee(__('Replace your submission'));     // graded work is locked

        $this->actingAs($this->citra)->get($this->url())->assertOk()->assertDontSee('/ 100');
    }

    public function test_assignment_page_shows_lecturers_how_many_need_grading(): void
    {
        $this->submissionBy($this->ani);
        $this->submissionBy($this->budi, ['score' => 80, 'graded_at' => now()]);

        $this->actingAs($this->lecturer)->get($this->url())
            ->assertOk()
            ->assertSee($this->url('/submissions'))
            ->assertSee($this->url('/submissions?filter=ungraded'));
    }

    public function test_lecturer_downloads_every_submission_as_one_zip(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('submissions/'.$this->assignment->id.'/abc.pdf', '%PDF ani');
        $this->submissionBy($this->ani, ['file_path' => 'submissions/'.$this->assignment->id.'/abc.pdf', 'original_name' => 'erd ani.pdf', 'text' => null]);
        $this->submissionBy($this->budi, ['text' => 'Link: github.com/budi', 'is_late' => true]);

        $response = $this->actingAs($this->lecturer)->get($this->url('/submissions/download'))->assertOk();
        $this->assertStringContainsString('submissions.zip', $response->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $aniFile = $this->ani->nrp_nip.' - Ani Lestari/erd ani.pdf';
        $budiText = $this->budi->nrp_nip.' - Budi Santoso (late)/online-text.txt';
        $entries = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $this->assertEqualsCanonicalizing([$aniFile, $budiText], $entries);
        $this->assertSame('%PDF ani', $zip->getFromName($aniFile));
        $this->assertSame('Link: github.com/budi', $zip->getFromName($budiText));
        $zip->close();
    }

    public function test_zip_download_is_for_lecturers_and_needs_submissions(): void
    {
        $this->actingAs($this->lecturer)->from($this->url('/submissions'))->get($this->url('/submissions/download'))
            ->assertRedirect($this->url('/submissions'))->assertSessionHas('error');

        $this->submissionBy($this->ani);
        $this->actingAs($this->ani)->get($this->url('/submissions/download'))->assertForbidden();
        $this->actingAs(User::factory()->lecturer()->create())->get($this->url('/submissions/download'))->assertForbidden();
    }

    public function test_submissions_table_shows_25_students_per_page(): void
    {
        foreach (range(1, 27) as $n) {
            $this->course->members()->attach(User::factory()->create(['name' => sprintf('Zz Mahasiswa %02d', $n)])->id,
                ['role_in_course' => Enrollment::ROLE_STUDENT, 'enrolled_at' => now()]);
        }

        $this->actingAs($this->lecturer)->get($this->url('/submissions'))
            ->assertOk()->assertSee('Zz Mahasiswa 22')->assertDontSee('Zz Mahasiswa 23');
        $this->actingAs($this->lecturer)->get($this->url('/submissions?page=2'))
            ->assertOk()->assertSee('Zz Mahasiswa 23')->assertSee('Zz Mahasiswa 27');
    }

    public function test_score_format(): void
    {
        $this->assertSame('85', Score::format('85.00'));
        $this->assertSame('72.5', Score::format(72.5));
        $this->assertSame('0', Score::format(0));
        $this->assertSame('–', Score::format(null));
        $this->assertSame('87.5 / 100', Score::outOf('87.50', 100));
    }
}
