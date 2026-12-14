<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Question;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The course question bank (FR-21): multiple choice (one right answer), true/false,
 * short answer and essay. Quizzes pick their questions from here.
 * Questions that students have already answered are locked; lecturers duplicate them instead.
 */
class QuestionController extends Controller
{
    public function index(Request $request, Course $course): View
    {
        $this->authorize('manage', $course);

        $type = in_array($request->query('type'), Question::TYPES, true) ? $request->query('type') : null;
        $search = trim((string) $request->query('q'));

        $questions = $course->questions()
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($search !== '', fn ($q) => $q->where('text', 'like', '%'.$search.'%'))
            ->withCount(['quizzes', 'answers'])
            ->with('options')
            ->latest('id')
            ->paginate(25)                        // NFR-05
            ->withQueryString();

        return view('questions.index', [
            'course' => $course,
            'questions' => $questions,
            'type' => $type,
            'search' => $search,
            'total' => $course->questions()->count(),
        ]);
    }

    public function create(Request $request, Course $course): View
    {
        $this->authorize('manage', $course);

        $type = in_array($request->query('type'), Question::TYPES, true) ? $request->query('type') : Question::TYPE_MC;

        return view('questions.create', [
            'course' => $course,
            'question' => new Question(['type' => $type, 'points' => 1]),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        [$attributes, $options] = $this->validated($request);

        $question = DB::transaction(function () use ($course, $attributes, $options) {
            $question = $course->questions()->create($attributes);
            $question->options()->createMany($options);

            return $question;
        });

        activity('question.created', $question, 'Added question: '.Str::limit($question->text, 80));

        $redirect = $request->boolean('add_another')
            ? redirect()->route('courses.questions.create', [$course, 'type' => $question->type])
            : redirect()->route('courses.questions.index', $course);

        return $redirect->with('status', __('Question added to the bank.'));
    }

    public function edit(Course $course, Question $question): View|RedirectResponse
    {
        $this->authorize('manage', $course);

        if ($question->isLocked()) {
            return redirect()->route('courses.questions.index', $course)
                ->with('error', __('Students have answered this question, so it can no longer be changed. Duplicate it instead.'));
        }

        return view('questions.edit', ['course' => $course, 'question' => $question->load('options')]);
    }

    public function update(Request $request, Course $course, Question $question): RedirectResponse
    {
        $this->authorize('manage', $course);

        if ($question->isLocked()) {
            return redirect()->route('courses.questions.index', $course)
                ->with('error', __('Students have answered this question, so it can no longer be changed. Duplicate it instead.'));
        }

        [$attributes, $options] = $this->validated($request);

        DB::transaction(function () use ($question, $attributes, $options) {
            $question->update($attributes);
            $question->options()->delete();          // nobody answered yet, so the old options can go
            $question->options()->createMany($options);
        });

        activity('question.updated', $question, 'Edited question: '.Str::limit($question->text, 80));

        return redirect()->route('courses.questions.index', $course)->with('status', __('Question saved.'));
    }

    public function destroy(Course $course, Question $question): RedirectResponse
    {
        $this->authorize('manage', $course);

        if ($question->isLocked()) {
            return back()->with('error', __('Students have answered this question, so it cannot be deleted.'));
        }

        $question->delete();                         // also leaves any quiz it was in (cascade)
        activity('question.deleted', null, 'Deleted question: '.Str::limit($question->text, 80));

        return back()->with('status', __('Question deleted.'));
    }

    /** Copy a question (with its options) so a locked one can be reused with changes. */
    public function duplicate(Course $course, Question $question): RedirectResponse
    {
        $this->authorize('manage', $course);

        $copy = DB::transaction(function () use ($question) {
            $copy = $question->replicate();
            $copy->save();
            $copy->options()->createMany($question->options->map->only(['text', 'is_correct'])->all());

            return $copy;
        });

        activity('question.created', $copy, 'Duplicated question: '.Str::limit($copy->text, 80));

        return redirect()->route('courses.questions.edit', [$course, $copy])->with('status', __('Copy made. Edit it below.'));
    }

    // ------------------------------------------------------------------------

    /**
     * @return array{0: array<string, mixed>, 1: list<array{text: string, is_correct: bool}>}
     */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Question::TYPES)],
            'text' => ['required', 'string', 'max:5000'],
            'points' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
            'options' => ['nullable', 'array', 'max:'.Question::MAX_OPTIONS],
            'options.*' => ['nullable', 'string', 'max:1000'],
            'correct' => ['nullable', 'integer'],
            'tf_answer' => ['nullable', Rule::in(['true', 'false'])],
        ]);

        $attributes = ['type' => $data['type'], 'text' => trim($data['text']), 'points' => $data['points']];

        return [$attributes, match ($data['type']) {
            Question::TYPE_MC => $this->multipleChoiceOptions($data),
            Question::TYPE_TF => $this->trueFalseOptions($data),
            default => [],                           // short answer and essay: graded by hand (FR-19)
        }];
    }

    /** Keep the filled-in options; exactly one must be marked right. */
    protected function multipleChoiceOptions(array $data): array
    {
        $options = [];
        foreach ($data['options'] ?? [] as $index => $text) {
            if (trim((string) $text) !== '') {
                $options[] = ['text' => trim($text), 'is_correct' => (int) ($data['correct'] ?? -1) === (int) $index];
            }
        }

        if (count($options) < 2) {
            throw ValidationException::withMessages(['options' => __('Give at least two answer options.')]);
        }

        if (collect($options)->where('is_correct', true)->count() !== 1) {
            throw ValidationException::withMessages(['correct' => __('Mark which filled-in option is the right answer.')]);
        }

        return $options;
    }

    protected function trueFalseOptions(array $data): array
    {
        if (! isset($data['tf_answer'])) {
            throw ValidationException::withMessages(['tf_answer' => __('Choose whether the statement is true or false.')]);
        }

        return [
            ['text' => Question::TRUE_TEXT, 'is_correct' => $data['tf_answer'] === 'true'],
            ['text' => Question::FALSE_TEXT, 'is_correct' => $data['tf_answer'] === 'false'],
        ];
    }
}
