<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Course;
use App\Notifications\CourseActivityNotification;
use App\Support\CourseNotifier;
use App\Support\FormTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Assignments inside course sections (FR-14). Lecturers of the course and admins manage them;
 * every member can open them. Routes: routes/assessments.php (courses.assignments.*).
 */
class AssignmentController extends Controller
{
    public function create(Request $request, Course $course): View
    {
        $this->authorize('manage', $course);

        $assignment = new Assignment([
            'section_id' => $request->integer('section') ?: null,
            'max_score' => 100,
        ]);

        return view('assignments.create', $this->formData($course, $assignment));
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $assignment = Assignment::create($this->validated($request, $course));

        activity('assignment.created', $assignment, 'Created assignment '.$assignment->title);

        CourseNotifier::toStudents($course, CourseActivityNotification::newAssignment(
            $assignment, route('courses.assignments.show', [$course, $assignment])
        ));

        return redirect()->route('courses.assignments.show', [$course, $assignment])
            ->with('status', __('Assignment created.'));
    }

    public function show(Request $request, Course $course, Assignment $assignment): View
    {
        $this->authorize('view', $course);

        $user = $request->user();
        $assignment->load('section');
        $canManage = $user->can('manage', $course);
        $canSubmit = $user->can('submit', $assignment);

        return view('assignments.show', [
            'course' => $course,
            'assignment' => $assignment,
            'canManage' => $canManage,
            'canSubmit' => $canSubmit,
            'submission' => $canSubmit ? $assignment->submissionFor($user)?->load('grader:id,name') : null,
            'submittedCount' => $canManage ? $assignment->submissions()->count() : null,
            'ungradedCount' => $canManage ? $assignment->submissions()->whereNull('graded_at')->count() : null,
            'studentCount' => $canManage ? $course->students()->count() : null,
        ]);
    }

    public function edit(Course $course, Assignment $assignment): View
    {
        $this->authorize('manage', $course);

        return view('assignments.edit', $this->formData($course, $assignment));
    }

    public function update(Request $request, Course $course, Assignment $assignment): RedirectResponse
    {
        $this->authorize('manage', $course);

        $assignment->update($this->validated($request, $course));

        activity('assignment.updated', $assignment, 'Updated assignment '.$assignment->title);

        return redirect()->route('courses.assignments.show', [$course, $assignment])
            ->with('status', __('Assignment saved.'));
    }

    public function destroy(Course $course, Assignment $assignment): RedirectResponse
    {
        $this->authorize('manage', $course);

        $title = $assignment->title;
        $assignment->delete();                                            // submissions go with it (cascade)
        Storage::disk('local')->deleteDirectory('submissions/'.$assignment->id);

        activity('assignment.deleted', null, 'Deleted assignment '.$title);

        return redirect()->route('courses.show', $course)
            ->with('status', __('Assignment :title deleted.', ['title' => $title]));
    }

    // ------------------------------------------------------------------------

    protected function formData(Course $course, Assignment $assignment): array
    {
        return [
            'course' => $course,
            'assignment' => $assignment,
            'sections' => $course->sections()->get(['id', 'title']),
            'fileTypes' => config('moodie.assignments.file_types'),
        ];
    }

    /** Validate the form and turn it into model attributes (times converted to UTC). */
    protected function validated(Request $request, Course $course): array
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('course_id', $course->id)],
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'open_at' => ['nullable', 'date'],
            'due_at' => array_filter(['nullable', 'date', $request->filled('open_at') ? 'after:open_at' : null]),
            'max_score' => ['required', 'integer', 'min:1', 'max:'.config('moodie.assignments.max_score')],
            'allowed_types' => ['nullable', 'array'],
            'allowed_types.*' => ['string', Rule::in(config('moodie.assignments.file_types'))],
        ]);

        // Keep the lecturer's choice in the order of the config list, e.g. "pdf,docx,zip".
        $types = array_values(array_intersect(config('moodie.assignments.file_types'), $data['allowed_types'] ?? []));

        return [
            'section_id' => $data['section_id'],
            'title' => trim($data['title']),
            'instructions' => isset($data['instructions']) ? trim($data['instructions']) : null,
            'open_at' => FormTime::toUtc($data['open_at'] ?? null),
            'due_at' => FormTime::toUtc($data['due_at'] ?? null),
            'max_score' => $data['max_score'],
            'allowed_types' => $types ? implode(',', $types) : null,
        ];
    }
}
