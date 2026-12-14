<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Quiz;
use App\Notifications\CourseActivityNotification;
use App\Services\QuizAttemptService;
use App\Support\CourseNotifier;
use App\Support\FormTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Quizzes inside course sections (FR-17): settings and the quiz page.
 * Questions come from the course question bank (QuizQuestionController);
 * students take the quiz through QuizAttemptController.
 */
class QuizController extends Controller
{
    public function create(Request $request, Course $course): View
    {
        $this->authorize('manage', $course);

        $quiz = new Quiz([
            'section_id' => $request->integer('section') ?: null,
            'time_limit_min' => 30,
            'max_attempts' => 1,
        ]);

        return view('quizzes.create', $this->formData($course, $quiz));
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $quiz = Quiz::create($this->validated($request, $course));

        activity('quiz.created', $quiz, 'Created quiz '.$quiz->title);

        CourseNotifier::toStudents($course, CourseActivityNotification::newQuiz(
            $quiz, route('courses.quizzes.show', [$course, $quiz])
        ));

        // Next step: pick the questions.
        return redirect()->route('courses.quizzes.questions.index', [$course, $quiz])
            ->with('status', __('Quiz created. Now add questions from the bank.'));
    }

    public function show(Request $request, Course $course, Quiz $quiz, QuizAttemptService $attempts): View
    {
        $this->authorize('view', $course);

        $user = $request->user();
        $canManage = $user->can('manage', $course);
        $canAttempt = $user->can('attempt', $quiz);
        $quiz->load('section');

        if ($canAttempt) {
            $attempts->finishOverdue($quiz, $user);      // time ran out while they were away
        }

        return view('quizzes.show', [
            'course' => $course,
            'quiz' => $quiz,
            'canManage' => $canManage,
            // Only lecturers see the questions here; students see them when they take the quiz.
            'questions' => $canManage ? $quiz->questions()->with('options')->get() : collect(),
            'questionCount' => $quiz->questions()->count(),
            'toGradeCount' => $canManage
                ? $quiz->attempts()->finished()->whereHas('answers', fn ($a) => $a->whereNull('points_awarded'))->count()
                : 0,
            'totalPoints' => $quiz->totalPoints(),
            // The signed-in student's attempts (FR-17)
            'canAttempt' => $canAttempt,
            'myAttempts' => $canAttempt ? $quiz->attempts()->where('user_id', $user->id)->oldest('id')->get() : collect(),
            'startBlockedBy' => $canAttempt ? $attempts->cannotStartReason($quiz, $user) : null,
        ]);
    }

    public function edit(Course $course, Quiz $quiz): View
    {
        $this->authorize('manage', $course);

        return view('quizzes.edit', $this->formData($course, $quiz));
    }

    public function update(Request $request, Course $course, Quiz $quiz): RedirectResponse
    {
        $this->authorize('manage', $course);

        $quiz->update($this->validated($request, $course));

        activity('quiz.updated', $quiz, 'Updated quiz '.$quiz->title);

        return redirect()->route('courses.quizzes.show', [$course, $quiz])->with('status', __('Quiz saved.'));
    }

    public function destroy(Course $course, Quiz $quiz): RedirectResponse
    {
        $this->authorize('manage', $course);

        $title = $quiz->title;
        $quiz->delete();                             // attempts and answers go with it (cascade)

        activity('quiz.deleted', null, 'Deleted quiz '.$title);

        return redirect()->route('courses.show', $course)->with('status', __('Quiz :title deleted.', ['title' => $title]));
    }

    // ------------------------------------------------------------------------

    protected function formData(Course $course, Quiz $quiz): array
    {
        return [
            'course' => $course,
            'quiz' => $quiz,
            'sections' => $course->sections()->get(['id', 'title']),
        ];
    }

    protected function validated(Request $request, Course $course): array
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('course_id', $course->id)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'time_limit_min' => ['nullable', 'integer', 'min:1', 'max:'.Quiz::MAX_TIME_LIMIT_MIN],
            'open_at' => ['nullable', 'date'],
            'close_at' => array_filter(['nullable', 'date', $request->filled('open_at') ? 'after:open_at' : null]),
            'max_attempts' => ['required', 'integer', 'min:1', 'max:'.Quiz::MAX_ATTEMPTS],
            'shuffle' => ['boolean'],
        ]);

        return [
            'section_id' => $data['section_id'],
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'time_limit_min' => $data['time_limit_min'] ?? null,
            'open_at' => FormTime::toUtc($data['open_at'] ?? null),
            'close_at' => FormTime::toUtc($data['close_at'] ?? null),
            'max_attempts' => $data['max_attempts'],
            'shuffle' => $request->boolean('shuffle'),
        ];
    }
}
