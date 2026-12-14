<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\QuizAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Students take quizzes (FR-17, FR-18): start or resume, autosave, hand in, see the result.
 * Lecturers can open any attempt read-only. The rules live in QuizAttemptService.
 */
class QuizAttemptController extends Controller
{
    public function __construct(private QuizAttemptService $attempts) {}

    public function store(Request $request, Course $course, Quiz $quiz): RedirectResponse
    {
        $this->authorize('view', $course);
        $this->authorize('attempt', $quiz);

        $user = $request->user();

        if (! $this->attempts->inProgress($quiz, $user) && ($reason = $this->attempts->cannotStartReason($quiz, $user))) {
            return redirect()->route('courses.quizzes.show', [$course, $quiz])->with('error', $reason);
        }

        $attempt = $this->attempts->start($quiz, $user);

        return redirect()->route('courses.quizzes.attempts.show', [$course, $quiz, $attempt]);
    }

    /** The quiz to answer while the attempt runs; the result once it is handed in. */
    public function show(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt): View
    {
        $this->authorize('view', $course);
        $isOwner = $attempt->user_id === $request->user()->id;
        abort_unless($isOwner || $request->user()->can('manage', $course), 403);

        $attempt->setRelation('quiz', $quiz);
        if (! $attempt->isFinished() && $attempt->isOverdue()) {
            $this->attempts->finish($attempt);
        }

        $questions = $this->attempts->questionsFor($attempt);
        $answers = $attempt->answers()->get()->keyBy('question_id');

        if (! $attempt->isFinished() && $isOwner) {
            return view('quizzes.attempt', [
                'course' => $course,
                'quiz' => $quiz,
                'attempt' => $attempt,
                'questions' => $questions,
                'answers' => $answers,
                'secondsLeft' => $attempt->secondsLeft(),
            ]);
        }

        return view('quizzes.review', [
            'course' => $course,
            'quiz' => $quiz,
            'attempt' => $attempt->load('student:id,name,nrp_nip'),
            'questions' => $questions,
            'answers' => $answers,
            'isOwner' => $isOwner,
            // Right answers stay hidden from students until the quiz closes, so they cannot be passed around.
            'showRightAnswers' => ! $isOwner || $quiz->isClosed(),
            'totalPoints' => $questions->sum('points'),
            // Lecturers grade short answers and essays on this page (FR-19).
            'canGrade' => ! $isOwner && $attempt->isFinished() && $request->user()->can('manage', $course)
                && $questions->contains(fn ($q) => ! $q->isAutoGraded()),
        ]);
    }

    /** Lecturers see the quiz exactly as students do, without starting an attempt ("preview only" in the PRD). */
    public function preview(Course $course, Quiz $quiz): View
    {
        $this->authorize('manage', $course);

        return view('quizzes.attempt', [
            'course' => $course,
            'quiz' => $quiz,
            'attempt' => null,
            'questions' => $quiz->questions()->with('options')->get(),
            'answers' => collect(),
            'secondsLeft' => $quiz->time_limit_min ? $quiz->time_limit_min * 60 : null,
            'preview' => true,
        ]);
    }

    /** Autosave (JSON) or the Save / Submit buttons (form). */
    public function save(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $course);
        abort_unless($attempt->user_id === $request->user()->id, 403);

        $attempt->setRelation('quiz', $quiz);
        $resultUrl = route('courses.quizzes.attempts.show', [$course, $quiz, $attempt]);

        if (! $attempt->isFinished() && $attempt->isOverdue()) {
            $this->attempts->finish($attempt);         // too late: keep what was saved before the deadline
        }

        if ($attempt->isFinished()) {
            return $request->wantsJson()
                ? response()->json(['finished' => true, 'redirect' => $resultUrl])
                : redirect($resultUrl)->with('error', __('Time is up. Your answers saved before the deadline were handed in.'));
        }

        $data = $request->validate([
            'answers' => ['nullable', 'array'],                 // option ids or text; the service checks each one
            'action' => ['nullable', 'in:save,finish'],
        ]);

        $this->attempts->saveAnswers($attempt, $data['answers'] ?? []);

        if (($data['action'] ?? 'save') === 'finish') {
            $this->attempts->finish($attempt);

            return redirect($resultUrl)->with('status', __('Your answers have been handed in.'));
        }

        return $request->wantsJson()
            ? response()->json(['saved_at' => local_time(now(), 'H:i:s')])
            : back()->with('status', __('Answers saved.'));
    }
}
