<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Submission;
use App\Rules\AllowedUploadType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Students hand in an assignment (FR-15): a file, an online text, or both.
 * One submission per student; sending again replaces it until the due date (and until it is graded).
 * A first submission after the due date is still accepted and marked late.
 * Uploads are checked by extension and by content type (NFR-03) and sit on the private `local` disk
 * under submissions/{assignment_id}.
 */
class SubmissionController extends Controller
{
    public function store(Request $request, Course $course, Assignment $assignment): RedirectResponse
    {
        $this->authorize('view', $course);
        $this->authorize('submit', $assignment);

        $user = $request->user();
        $back = redirect()->route('courses.assignments.show', [$course, $assignment]);

        if (! $assignment->hasOpened()) {
            return $back->with('error', __('This assignment is not open yet.'));
        }

        $submission = $assignment->submissionFor($user);

        if ($submission?->isGraded()) {
            return $back->with('error', __('Your work has been graded and can no longer be changed.'));
        }

        if ($submission && $assignment->isPastDue()) {
            return $back->with('error', __('The due date has passed, so your submission can no longer be changed.'));
        }

        $types = $assignment->uploadExtensions();
        $data = $request->validate([
            // Both the file name and the content must be an allowed type (NFR-03).
            'file' => ['nullable', 'file', 'extensions:'.implode(',', $types), new AllowedUploadType($types),
                'max:'.config('moodie.assignments.max_file_kb')],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        $file = $request->file('file');
        $text = trim($data['text'] ?? '') ?: null;

        // A resubmission without a new file keeps the file sent earlier.
        if (! $file && ! $text && ! $submission?->hasFile()) {
            return back()->withErrors(['file' => __('Upload a file or write your answer.')])->withInput();
        }

        $submission ??= new Submission(['assignment_id' => $assignment->id, 'user_id' => $user->id]);
        $isNew = ! $submission->exists;
        $oldFile = $submission->file_path;

        if ($file) {
            $submission->fill([
                'file_path' => $file->store('submissions/'.$assignment->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            ]);
        }

        $submission->fill([
            'text' => $text,
            'submitted_at' => now(),
            'is_late' => $assignment->isPastDue(),
        ])->save();

        if ($file && $oldFile) {
            Storage::disk('local')->delete($oldFile);
        }

        activity($isNew ? 'submission.created' : 'submission.updated', $submission,
            ($isNew ? 'Submitted ' : 'Resubmitted ').$assignment->title.($submission->is_late ? ' (late)' : ''));

        return $back->with('status', $submission->is_late
            ? __('Your work was submitted after the due date and is marked late.')
            : __('Your work has been submitted.'));
    }

    /** Download a submitted file: the student who sent it, the course lecturers and admins. */
    public function file(Request $request, Course $course, Assignment $assignment, Submission $submission): StreamedResponse
    {
        $this->authorize('view', $course);
        abort_unless($submission->user_id === $request->user()->id || $request->user()->can('manage', $course), 403);
        abort_unless($submission->hasFile() && Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path, $submission->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
