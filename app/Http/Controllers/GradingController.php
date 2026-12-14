<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Submission;
use App\Notifications\CourseActivityNotification;
use App\Support\CourseNotifier;
use App\Support\Score;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lecturers review and grade assignment submissions (FR-16): score and written feedback.
 * The student is notified when a grade is given or changed.
 */
class GradingController extends Controller
{
    public const FILTERS = ['all', 'ungraded', 'missing'];

    /** Every student in the course with their submission, if any. */
    public function index(Request $request, Course $course, Assignment $assignment): View
    {
        $this->authorize('manage', $course);

        $students = $course->students()->orderBy('users.name')->get(['users.id', 'users.name', 'users.nrp_nip', 'users.avatar_path']);
        $submissions = $assignment->submissions()->get()->keyBy('user_id');

        $rows = $students->map(fn ($student) => (object) [
            'student' => $student,
            'submission' => $submissions->get($student->id),
        ]);

        $counts = [
            'all' => $rows->count(),
            'ungraded' => $rows->filter(fn ($r) => $r->submission && ! $r->submission->isGraded())->count(),
            'missing' => $rows->filter(fn ($r) => ! $r->submission)->count(),
        ];

        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $rows = match ($filter) {
            'ungraded' => $rows->filter(fn ($r) => $r->submission && ! $r->submission->isGraded()),
            'missing' => $rows->filter(fn ($r) => ! $r->submission),
            default => $rows,
        };

        return view('assignments.submissions.index', [
            'course' => $course,
            'assignment' => $assignment,
            'rows' => $rows,
            'counts' => $counts,
            'filter' => $filter,
        ]);
    }

    /** One submission with the grading form. */
    public function show(Course $course, Assignment $assignment, Submission $submission): View
    {
        $this->authorize('manage', $course);

        $submission->load(['student:id,name,nrp_nip,avatar_path', 'grader:id,name']);

        return view('assignments.submissions.show', [
            'course' => $course,
            'assignment' => $assignment,
            'submission' => $submission,
        ]);
    }

    public function update(Request $request, Course $course, Assignment $assignment, Submission $submission): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $request->validate([
            'score' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.$assignment->max_score],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        $submission->fill([
            'score' => $data['score'],
            'feedback' => isset($data['feedback']) ? trim($data['feedback']) : null,
        ]);
        $changed = ! $submission->isGraded() || $submission->isDirty(['score', 'feedback']);

        $submission->fill(['graded_by' => $request->user()->id, 'graded_at' => now()])->save();
        $submission->load('student');

        if ($changed) {
            CourseNotifier::toUser($submission->student, CourseActivityNotification::gradeReleased(
                $submission, route('courses.assignments.show', [$course, $assignment])
            ));
        }

        activity('submission.graded', $submission,
            'Graded '.$submission->student->name.' on '.$assignment->title.': '.Score::outOf($submission->score, $assignment->max_score));

        // Carry on with the next ungraded submission, in name order.
        $next = $assignment->submissions()->whereNull('graded_at')->with('student:id,name')->get()
            ->sortBy(fn (Submission $s) => $s->student->name)->first();

        return $next
            ? redirect()->route('courses.assignments.submissions.show', [$course, $assignment, $next])
                ->with('status', __('Grade saved. Next: :name.', ['name' => $next->student->name]))
            : redirect()->route('courses.assignments.submissions.index', [$course, $assignment])
                ->with('status', __('Grade saved. Every submission is graded.'));
    }
}
