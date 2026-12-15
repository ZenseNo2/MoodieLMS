<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Materials: files, links, YouTube and text pages (FR-12, FR-13). */
class MaterialTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $outsider;

    private Course $course;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create();
        $this->section = Section::create(['course_id' => $this->course->id, 'title' => 'Minggu 1', 'position' => 0]);
    }

    private function url(string $path = ''): string
    {
        return '/courses/'.$this->course->id.'/materials'.$path;
    }

    public function test_lecturer_uploads_a_file_students_download_it_and_outsiders_get_403(): void
    {
        Notification::fake();

        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'file', 'section_id' => $this->section->id, 'title' => 'Slide 1',
            'file' => UploadedFile::fake()->create('slide-1.pdf', 300, 'application/pdf'),
        ])->assertRedirect();

        $material = Material::firstOrFail();
        Storage::disk('local')->assertExists($material->file_path);
        $this->assertStringStartsWith('materials/'.$this->course->id.'/', $material->file_path);
        $this->assertSame('slide-1.pdf', $material->original_name);

        Notification::assertSentTo($this->student, CourseActivityNotification::class,
            fn ($n) => $n->kind === 'material' && $n->url === route('courses.materials.show', [$this->course, $material]));

        $this->actingAs($this->student)->get($this->url("/{$material->id}"))->assertOk()->assertSee('Slide 1');
        $this->actingAs($this->student)->get($this->url("/{$material->id}/file"))->assertOk()->assertDownload('slide-1.pdf');
        $this->actingAs($this->outsider)->get($this->url("/{$material->id}/file"))->assertForbidden();
        $this->actingAs($this->outsider)->get($this->url("/{$material->id}"))->assertForbidden();
    }

    public function test_file_type_and_size_are_checked(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'file', 'section_id' => $this->section->id, 'title' => 'Virus',
            'file' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('file');

        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'file', 'section_id' => $this->section->id, 'title' => 'Besar',
            'file' => UploadedFile::fake()->create('besar.pdf', 20481, 'application/pdf'),
        ])->assertSessionHasErrors('file');

        $this->assertSame(0, Material::count());
    }

    public function test_youtube_link_is_embedded(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'link', 'section_id' => $this->section->id, 'title' => 'Video ERD',
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertRedirect();

        $material = Material::firstOrFail();
        $this->assertSame('dQw4w9WgXcQ', $material->youtubeId());
        $this->actingAs($this->student)->get($this->url("/{$material->id}"))->assertOk()->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);

        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'link', 'section_id' => $this->section->id, 'title' => 'Bad', 'url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('url');
    }

    public function test_text_page_cannot_run_scripts(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'page', 'section_id' => $this->section->id, 'title' => 'Catatan',
            'body' => "# Judul\n\n<script>alert('x')</script>\n\n[klik](javascript:alert(1)) dan ![gambar](https://example.com/a.png)",
        ])->assertRedirect();

        $html = $this->actingAs($this->student)->get($this->url('/'.Material::firstOrFail()->id))->assertOk()->getContent();

        $this->assertStringContainsString('<h1>Judul</h1>', $html);
        $this->assertStringContainsString('<img src="https://example.com/a.png"', $html);
        $this->assertStringNotContainsString("<script>alert('x')</script>", $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function test_only_lecturers_manage_materials_and_sections_must_belong_to_the_course(): void
    {
        $form = ['type' => 'link', 'section_id' => $this->section->id, 'title' => 'Link', 'url' => 'https://example.com'];

        $this->actingAs($this->student)->get($this->url('/create'))->assertForbidden();
        $this->actingAs($this->student)->post($this->url(), $form)->assertForbidden();

        $otherSection = Section::create(['course_id' => Course::factory()->create()->id, 'title' => 'Lain', 'position' => 0]);
        $this->actingAs($this->lecturer)->post($this->url(), ['section_id' => $otherSection->id] + $form)->assertSessionHasErrors('section_id');
    }

    public function test_lecturer_edits_and_deletes_a_material(): void
    {
        $this->actingAs($this->lecturer)->post($this->url(), [
            'type' => 'file', 'section_id' => $this->section->id, 'title' => 'Slide',
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ]);
        $material = Material::firstOrFail();
        $oldPath = $material->file_path;

        $this->actingAs($this->lecturer)->put($this->url("/{$material->id}"), [
            'section_id' => $this->section->id, 'title' => 'Slide revisi',
            'file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'),
        ])->assertRedirect($this->url("/{$material->id}"));

        $material->refresh();
        $this->assertSame('Slide revisi', $material->title);
        $this->assertSame('b.pdf', $material->original_name);
        Storage::disk('local')->assertMissing($oldPath);

        $this->actingAs($this->student)->delete($this->url("/{$material->id}"))->assertForbidden();
        $this->actingAs($this->lecturer)->delete($this->url("/{$material->id}"))->assertRedirect();
        $this->assertSame(0, Material::count());
        Storage::disk('local')->assertMissing($material->file_path);
    }

    public function test_material_of_another_course_is_404(): void
    {
        $other = Course::factory()->withMember($this->student)->create();
        $section = Section::create(['course_id' => $other->id, 'title' => 'Lain', 'position' => 0]);
        $material = Material::create(['section_id' => $section->id, 'type' => 'link', 'title' => 'X', 'url' => 'https://example.com']);

        $this->actingAs($this->student)->get($this->url("/{$material->id}"))->assertNotFound();
    }
}
