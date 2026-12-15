<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Material;
use App\Notifications\CourseActivityNotification;
use App\Support\CourseNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Course materials (FR-12, FR-13): uploaded files, links (YouTube links play inline) and text pages.
 * Files live on the private `local` disk and are only served to course members (NFR-03).
 */
class MaterialController extends Controller
{
    public const FILE_RULE = 'mimes:pdf,ppt,pptx,doc,docx,zip';
    public const MAX_FILE_KB = 20480;   // 20 MB

    public function create(Request $request, Course $course): View
    {
        $this->authorize('manage', $course);

        $type = in_array($request->query('type'), [Material::TYPE_FILE, Material::TYPE_LINK, Material::TYPE_PAGE], true)
            ? $request->query('type') : Material::TYPE_FILE;

        return view('materials.create', [
            'course' => $course,
            'material' => new Material(['type' => $type, 'section_id' => $request->integer('section') ?: null]),
            'sections' => $course->sections()->get(['id', 'title']),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $this->validated($request, $course);
        $material = new Material($data);
        $material->position = (int) Material::where('section_id', $data['section_id'])->max('position') + 1;

        if ($material->type === Material::TYPE_FILE) {
            $this->attachFile($request, $course, $material);
        }

        $material->save();
        activity('material.created', $material, 'Added material '.$material->title.' to '.$course->code);

        CourseNotifier::toStudents($course, CourseActivityNotification::newMaterial(
            $material, route('courses.materials.show', [$course, $material])
        ));

        return redirect()->to(route('courses.show', $course).'#section-'.$material->section_id)
            ->with('status', __('Material added.'));
    }

    public function show(Course $course, Material $material): View
    {
        $this->authorize('view', $course);

        return view('materials.show', [
            'course' => $course,
            'material' => $material->load('section:id,title'),
            'canManage' => auth()->user()->can('manage', $course),
        ]);
    }

    public function edit(Course $course, Material $material): View
    {
        $this->authorize('manage', $course);

        return view('materials.edit', [
            'course' => $course,
            'material' => $material,
            'sections' => $course->sections()->get(['id', 'title']),
        ]);
    }

    public function update(Request $request, Course $course, Material $material): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $this->validated($request, $course, $material);
        unset($data['type']);                                   // the kind of material is fixed once created
        $material->fill($data);

        if ($material->type === Material::TYPE_FILE && $request->hasFile('file')) {
            $old = $material->file_path;
            $this->attachFile($request, $course, $material);
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        }

        $material->save();
        activity('material.updated', $material, 'Updated material '.$material->title);

        return redirect()->route('courses.materials.show', [$course, $material])->with('status', __('Material saved.'));
    }

    public function destroy(Course $course, Material $material): RedirectResponse
    {
        $this->authorize('manage', $course);

        if ($material->file_path) {
            Storage::disk('local')->delete($material->file_path);
        }

        $sectionId = $material->section_id;
        $material->delete();
        activity('material.deleted', null, 'Deleted material '.$material->title.' from '.$course->code);

        return redirect()->to(route('courses.show', $course).'#section-'.$sectionId)
            ->with('status', __('Material deleted.'));
    }

    /** Private download, members and admins only; everyone else gets 403. */
    public function file(Course $course, Material $material): StreamedResponse
    {
        $this->authorize('view', $course);
        abort_unless($material->file_path && Storage::disk('local')->exists($material->file_path), 404);

        return Storage::disk('local')->download($material->file_path, $material->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ------------------------------------------------------------------------

    protected function validated(Request $request, Course $course, ?Material $material = null): array
    {
        $type = $material?->type ?? $request->input('type');
        $needsFile = $type === Material::TYPE_FILE && ! $material?->file_path;

        $data = $request->validate([
            'type' => $material ? ['nullable'] : ['required', Rule::in([Material::TYPE_FILE, Material::TYPE_LINK, Material::TYPE_PAGE])],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('course_id', $course->id)],
            'title' => ['required', 'string', 'max:255'],
            'file' => [$needsFile ? 'required' : 'nullable', 'file', self::FILE_RULE, 'max:'.self::MAX_FILE_KB],
            'url' => [$type === Material::TYPE_LINK ? 'required' : 'nullable', 'url:http,https', 'max:2048'],
            'body' => [$type === Material::TYPE_PAGE ? 'required' : 'nullable', 'string', 'max:50000'],
        ]);

        return [
            'type' => $type,
            'section_id' => $data['section_id'],
            'title' => trim($data['title']),
            'url' => $type === Material::TYPE_LINK ? trim($data['url']) : null,
            'body' => $type === Material::TYPE_PAGE ? $data['body'] : null,
        ];
    }

    protected function attachFile(Request $request, Course $course, Material $material): void
    {
        $file = $request->file('file');
        $material->file_path = $file->store('materials/'.$course->id, 'local');
        $material->original_name = mb_substr($file->getClientOriginalName(), 0, 255);
    }
}
