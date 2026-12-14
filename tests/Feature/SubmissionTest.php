<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Students hand in assignments; files stay private (FR-15). */
class SubmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $classmate;

    private User $outsider;

    private Course $course;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->classmate = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->withMember($this->classmate)
            ->create();
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
        $this->assignment = Assignment::create([
            'section_id' => $section->id, 'title' => 'Tugas ERD', 'max_score' => 100,
            'open_at' => now()->subDay(), 'due_at' => now()->addDay(), 'allowed_types' => 'pdf,jpg',
        ]);
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/assignments/{$this->assignment->id}".$path;
    }

    private function submit(User $user, array $data): TestResponse
    {
        return $this->actingAs($user)->post($this->url('/submission'), $data);
    }

    public function test_student_submits_a_file_on_time(): void
    {
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('erd.pdf', 300, 'application/pdf')])
            ->assertRedirect($this->url())
            ->assertSessionHas('status');

        $submission = Submission::firstOrFail();
        $this->assertSame($this->student->id, $submission->user_id);
        $this->assertSame('erd.pdf', $submission->original_name);
        $this->assertFalse($submission->is_late);
        $this->assertStringStartsWith('submissions/'.$this->assignment->id.'/', $submission->file_path);
        Storage::disk('local')->assertExists($submission->file_path);
        $this->assertDatabaseHas('activity_logs', ['action' => 'submission.created', 'subject_id' => $submission->id]);
    }

    public function test_text_only_submission_is_accepted(): void
    {
        $this->submit($this->student, ['text' => '  Jawaban saya.  '])->assertSessionHasNoErrors();

        $this->assertSame('Jawaban saya.', Submission::firstOrFail()->text);
    }

    public function test_work_after_the_due_date_is_marked_late(): void
    {
        $this->assignment->update(['due_at' => now()->subHour()]);

        $this->submit($this->student, ['text' => 'Maaf terlambat'])->assertSessionHasNoErrors();

        $this->assertTrue(Submission::firstOrFail()->is_late);
    }

    public function test_cannot_submit_before_the_assignment_opens(): void
    {
        $this->assignment->update(['open_at' => now()->addDay()]);

        $this->submit($this->student, ['text' => 'Terlalu awal'])->assertSessionHas('error');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_file_type_and_content_are_validated(): void
    {
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('laporan.docx', 10)])->assertSessionHasErrors('file');
        $this->submit($this->student, [])->assertSessionHasErrors('file');
        $this->submit($this->student, ['text' => '   '])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('submissions', 0);

        // Allowing .jpg also accepts .jpeg.
        $this->submit($this->student, ['file' => UploadedFile::fake()->image('foto.jpeg')])->assertSessionHasNoErrors();
    }

    public function test_file_size_is_limited(): void
    {
        config(['moodie.assignments.max_file_kb' => 100]);

        $this->submit($this->student, ['file' => UploadedFile::fake()->create('besar.pdf', 101, 'application/pdf')])
            ->assertSessionHasErrors('file');
    }

    public function test_resubmitting_replaces_the_file_and_keeps_one_submission(): void
    {
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('v1.pdf', 10, 'application/pdf')]);
        $oldPath = Submission::firstOrFail()->file_path;

        $this->submit($this->student, ['file' => UploadedFile::fake()->create('v2.pdf', 10, 'application/pdf')]);

        $this->assertDatabaseCount('submissions', 1);
        $submission = Submission::firstOrFail();
        $this->assertSame('v2.pdf', $submission->original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($submission->file_path);

        // Sending only text keeps the file from before.
        $this->submit($this->student, ['text' => 'Catatan tambahan']);
        $this->assertSame($submission->file_path, $submission->fresh()->file_path);
        $this->assertSame('Catatan tambahan', $submission->fresh()->text);
    }

    public function test_graded_work_can_no_longer_be_changed(): void
    {
        $this->submit($this->student, ['text' => 'Versi final']);
        Submission::firstOrFail()->update(['score' => 90, 'graded_at' => now(), 'graded_by' => $this->lecturer->id]);

        $this->submit($this->student, ['text' => 'Ubah setelah dinilai'])->assertSessionHas('error');

        $this->assertSame('Versi final', Submission::firstOrFail()->text);
    }

    public function test_only_enrolled_students_submit(): void
    {
        foreach ([$this->lecturer, User::factory()->admin()->create()] as $user) {
            $this->submit($user, ['text' => 'Bukan mahasiswa'])->assertForbidden();
        }
        $this->submit($this->outsider, ['text' => 'Bukan anggota'])->assertForbidden();

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_submitted_file_is_private(): void
    {
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('erd.pdf', 10, 'application/pdf')]);
        $fileUrl = $this->url('/submissions/'.Submission::firstOrFail()->id.'/file');

        $this->actingAs($this->student)->get($fileUrl)->assertOk()->assertDownload('erd.pdf');
        $this->actingAs($this->lecturer)->get($fileUrl)->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($fileUrl)->assertOk();
        $this->actingAs($this->classmate)->get($fileUrl)->assertForbidden();
        $this->actingAs($this->outsider)->get($fileUrl)->assertForbidden();
    }

    public function test_students_see_only_their_own_submission(): void
    {
        $this->submit($this->classmate, ['text' => 'Jawaban teman']);

        $this->actingAs($this->student)->get($this->url())
            ->assertOk()
            ->assertDontSee('Jawaban teman')
            ->assertSee(__('Hand in your work'));

        $this->actingAs($this->classmate)->get($this->url())
            ->assertOk()
            ->assertSee('Jawaban teman')
            ->assertSee(__('Replace your submission'));

        $this->actingAs($this->lecturer)->get($this->url())
            ->assertOk()
            ->assertDontSee(__('Hand in your work'))
            ->assertSee(__(':done of :total students', ['done' => 1, 'total' => 2]));
    }

    public function test_course_page_marks_submitted_assignments(): void
    {
        $this->submit($this->student, ['text' => 'Selesai']);

        $this->actingAs($this->student)->get("/courses/{$this->course->id}")->assertSee(__('Submitted'));
        $this->actingAs($this->classmate)->get("/courses/{$this->course->id}")->assertDontSee(__('Submitted'));
    }

    public function test_deleting_the_assignment_removes_its_files(): void
    {
        $this->submit($this->student, ['file' => UploadedFile::fake()->create('erd.pdf', 10, 'application/pdf')]);
        $path = Submission::firstOrFail()->file_path;

        $this->actingAs($this->lecturer)->delete($this->url());

        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_resubmitting_is_only_possible_until_the_due_date(): void
    {
        $this->submit($this->student, ['text' => 'Versi tepat waktu']);
        $this->travelTo($this->assignment->due_at->copy()->addMinute());

        $this->submit($this->student, ['text' => 'Versi setelah tenggat'])->assertSessionHas('error');
        $this->assertSame('Versi tepat waktu', Submission::firstOrFail()->text);
        $this->assertFalse(Submission::firstOrFail()->is_late);

        $this->actingAs($this->student)->get($this->url())
            ->assertSee(__('The due date has passed, so your submission can no longer be changed.'))
            ->assertDontSee(__('Replace your submission'));

        // Someone who has not handed in yet can still do so once, marked late.
        $this->submit($this->classmate, ['text' => 'Terlambat'])->assertSessionHasNoErrors();
        $this->assertTrue(Submission::where('user_id', $this->classmate->id)->firstOrFail()->is_late);
    }

    public function test_file_content_must_match_an_allowed_type(): void
    {
        // A real file named .pdf whose content is plain text (fake uploads only look at the name).
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, "just text, not a pdf\nsecond line\n");
        $disguised = new UploadedFile($path, 'tugas.pdf', null, null, true);

        $this->submit($this->student, ['file' => $disguised])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('submissions', 0);

        // A real Word file is a ZIP archive inside; it is accepted where .docx is allowed.
        $this->assignment->update(['allowed_types' => 'docx']);
        $docx = tempnam(sys_get_temp_dir(), 'upl');
        $zip = new \ZipArchive;
        $zip->open($docx, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->close();

        $this->submit($this->student, ['file' => new UploadedFile($docx, 'laporan.docx', null, null, true)])->assertSessionHasNoErrors();
        $this->assertSame('laporan.docx', Submission::firstOrFail()->original_name);
    }

    public function test_renamed_program_is_rejected_even_with_an_allowed_name(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF".str_repeat("\x00", 64).'This program cannot be run in DOS mode.');

        $this->submit($this->student, ['file' => new UploadedFile($path, 'erd.pdf', null, null, true)])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('submissions', 0);
    }
}
