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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Lecturers review and grade assignment submissions (FR-16): the submissions table,
 * download everything as one ZIP, score and written feedback.
 * The student is notified when a grade is given or changed.
 */
class GradingController extends Controller
{
    public const FILTERS = ['all', 'ungraded', 'missing'];

    public const PER_PAGE = 25;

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

        // 25 per page (NFR-05)
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginated = new LengthAwarePaginator($rows->values()->forPage($page, self::PER_PAGE), $rows->count(), self::PER_PAGE, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return view('assignments.submissions.index', [
            'course' => $course,
            'assignment' => $assignment,
            'rows' => $paginated,
            'counts' => $counts,
            'filter' => $filter,
            'submittedCount' => $submissions->count(),
        ]);
    }

    /** Every submission of this assignment in one ZIP (FR-16): a folder per student with their file and text. */
    public function download(Course $course, Assignment $assignment): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('manage', $course);

        $submissions = $assignment->submissions()->with('student:id,name,nrp_nip')->get();
        if ($submissions->isEmpty()) {
            return back()->with('error', __('Nothing to download yet: no student has submitted.'));
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'moodie-zip');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);

        foreach ($submissions as $submission) {
            $folder = $this->safeName($submission->student->nrp_nip.' - '.$submission->student->name.($submission->is_late ? ' (late)' : ''));

            if ($submission->hasFile() && Storage::disk('local')->exists($submission->file_path)) {
                $zip->addFile(Storage::disk('local')->path($submission->file_path), $folder.'/'.$this->safeName($submission->original_name ?? 'file'));
            }
            if (filled($submission->text)) {
                $zip->addFromString($folder.'/online-text.txt', $submission->text);
            }
        }
        $zip->close();

        activity('submission.downloaded', $assignment, 'Downloaded all submissions of '.$assignment->title);

        $name = $this->safeName($course->code.' - '.$assignment->title.' - submissions').'.zip';

        return response()->download($zipPath, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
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

    /** A file or folder name that works on Windows and Linux. */
    protected function safeName(string $name): string
    {
        $clean = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $name), ' .');

        return mb_substr($clean, 0, 120) ?: 'file';
    }
}
