<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Notifications\CourseActivityNotification;
use App\Services\QuizAttemptService;
use App\Support\CourseNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lecturers see every attempt of a quiz and grade short-answer and essay answers (FR-19).
 * The grading form sits on the attempt page (QuizAttemptController@show).
 */
class QuizGradingController extends Controller
{
    public const PER_PAGE = 25;                     // NFR-05

    public function __construct(private QuizAttemptService $attempts) {}

    public function index(Request $request, Course $course, Quiz $quiz): View
    {
        $this->authorize('manage', $course);

        $this->attempts->finishOverdue($quiz);
        $toGrade = $request->query('filter') === 'ungraded';

        $query = fn () => $quiz->attempts()
            ->withExists(['answers as pending' => fn ($q) => $q->whereNull('points_awarded')])
            ->when($toGrade, fn ($q) => $q->finished()->whereHas('answers', fn ($a) => $a->whereNull('points_awarded')));

        return view('quizzes.attempts', [
            'course' => $course,
            'quiz' => $quiz,
            'attempts' => $query()->with('student:id,name,nrp_nip,avatar_path')
                ->orderByRaw('finished_at is null')->latest('finished_at')->latest('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'filter' => $toGrade ? 'ungraded' : 'all',
            'counts' => [
                'all' => $quiz->attempts()->count(),
                'ungraded' => $quiz->attempts()->finished()->whereHas('answers', fn ($a) => $a->whereNull('points_awarded'))->count(),
            ],
            'totalPoints' => $quiz->totalPoints(),
        ]);
    }

    public function grade(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt): RedirectResponse
    {
        $this->authorize('manage', $course);
        $attempt->setRelation('quiz', $quiz);

        if (! $attempt->isFinished()) {
            return back()->with('error', __('This attempt is still in progress.'));
        }

        $request->validate(['points' => ['required', 'array']]);
        $changed = $this->attempts->gradeWritten($attempt, $request->input('points'));

        activity('quiz.graded', $attempt, 'Graded '.$quiz->title.' for user #'.$attempt->user_id);

        // Tell the student once everything is graded.
        if ($changed && ! $attempt->needsGrading()) {
            CourseNotifier::toUser($attempt->student, CourseActivityNotification::quizGraded(
                $attempt, route('courses.quizzes.attempts.show', [$course, $quiz, $attempt])
            ));
        }

        $next = $quiz->attempts()->finished()->whereKeyNot($attempt->id)
            ->whereHas('answers', fn ($a) => $a->whereNull('points_awarded'))
            ->oldest('finished_at')->first();

        return $next
            ? redirect()->route('courses.quizzes.attempts.show', [$course, $quiz, $next])->with('status', __('Points saved. Next attempt to grade.'))
            : redirect()->route('courses.quizzes.attempts.index', [$course, $quiz])->with('status', __('Points saved. Every attempt is graded.'));
    }
}
