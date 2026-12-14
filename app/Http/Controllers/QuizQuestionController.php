<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pick, order and remove the questions of a quiz from the course question bank (FR-17, FR-20).
 * After the first attempt the list is frozen, so every student answers the same questions.
 */
class QuizQuestionController extends Controller
{
    public function index(Request $request, Course $course, Quiz $quiz): View
    {
        $this->authorize('manage', $course);

        $chosen = $quiz->questions()->with('options')->get();
        $type = in_array($request->query('type'), Question::TYPES, true) ? $request->query('type') : null;

        $available = $course->questions()
            ->whereNotIn('id', $chosen->pluck('id'))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->latest('id')
            ->get();

        return view('quizzes.questions', [
            'course' => $course,
            'quiz' => $quiz,
            'chosen' => $chosen,
            'available' => $available,
            'type' => $type,
            'locked' => $quiz->hasAttempts(),
        ]);
    }

    /** Add the ticked bank questions to the end of the quiz. */
    public function store(Request $request, Course $course, Quiz $quiz): RedirectResponse
    {
        $this->authorize('manage', $course);
        if ($response = $this->refuseIfLocked($course, $quiz)) {
            return $response;
        }

        $data = $request->validate([
            'question_ids' => ['required', 'array'],
            'question_ids.*' => ['integer', Rule::exists('questions', 'id')->where('course_id', $course->id)],
        ], ['question_ids.required' => __('Tick at least one question to add.')]);

        $already = $quiz->questions()->pluck('questions.id');
        $position = (int) $quiz->questions()->max('quiz_question.position');
        $added = 0;

        foreach (array_unique($data['question_ids']) as $id) {
            if (! $already->contains($id)) {
                $quiz->questions()->attach($id, ['position' => ++$position]);
                $added++;
            }
        }

        return back()->with('status', trans_choice(':count question added.|:count questions added.', $added));
    }

    public function destroy(Course $course, Quiz $quiz, Question $question): RedirectResponse
    {
        $this->authorize('manage', $course);
        if ($response = $this->refuseIfLocked($course, $quiz)) {
            return $response;
        }

        $quiz->questions()->detach($question->id);
        $this->renumber($quiz, $quiz->questions()->pluck('questions.id')->all());

        return back()->with('status', __('Question removed from the quiz.'));
    }

    /** Move one question up or down by one place. */
    public function move(Request $request, Course $course, Quiz $quiz, Question $question): RedirectResponse
    {
        $this->authorize('manage', $course);
        if ($response = $this->refuseIfLocked($course, $quiz)) {
            return $response;
        }

        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $ids = $quiz->questions()->pluck('questions.id')->all();
        $from = array_search($question->id, $ids, true);
        abort_if($from === false, 404);

        $to = $direction === 'up' ? $from - 1 : $from + 1;
        if (isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->renumber($quiz, $ids);
        }

        return back();
    }

    // ------------------------------------------------------------------------

    protected function refuseIfLocked(Course $course, Quiz $quiz): ?RedirectResponse
    {
        if (! $quiz->hasAttempts()) {
            return null;
        }

        return redirect()->route('courses.quizzes.questions.index', [$course, $quiz])
            ->with('error', __('Students have started this quiz, so its questions can no longer change.'));
    }

    /** @param list<int> $ids question ids in their new order */
    protected function renumber(Quiz $quiz, array $ids): void
    {
        DB::transaction(function () use ($quiz, $ids) {
            foreach (array_values($ids) as $position => $id) {
                $quiz->questions()->updateExistingPivot($id, ['position' => $position]);
            }
        });
    }
}
