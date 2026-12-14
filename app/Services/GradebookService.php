<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use Illuminate\Support\Collection;

/**
 * Grades of a course (FR-22 to FR-24): one column per assignment and quiz, in course order.
 *
 *  - assignment: the graded score; "submitted" while waiting for the lecturer; empty when nothing was sent
 *  - quiz: the best finished attempt; "pending" while written answers still wait for the lecturer
 *  - total: the sum of all scores; items without a score count as 0 against the sum of all maximums
 */
class GradebookService
{
    public const STATUS_GRADED = 'graded';

    public const STATUS_PENDING = 'pending';       // a score exists but part of it still waits for grading (quiz)

    public const STATUS_SUBMITTED = 'submitted';   // handed in, no score yet (assignment)

    public const STATUS_MISSING = 'missing';

    public function __construct(private QuizAttemptService $attempts) {}

    /**
     * Assignments and quizzes in the order of the course sections.
     *
     * @return Collection<int, object{key: string, type: string, title: string, max: float, model: Assignment|Quiz}>
     */
    public function items(Course $course): Collection
    {
        $assignments = $course->assignments()
            ->select('assignments.*', 'sections.position as section_position')
            ->orderBy('sections.position')->orderBy('assignments.id')
            ->get()
            ->map(fn (Assignment $a) => (object) [
                'key' => 'a'.$a->id, 'type' => 'assignment', 'title' => $a->title,
                'max' => (float) $a->max_score, 'model' => $a, 'order' => [$a->section_position, 0, $a->id],
            ]);

        $quizzes = $course->quizzes()
            ->select('quizzes.*', 'sections.position as section_position')
            ->withSum('questions as total_points', 'points')
            ->orderBy('sections.position')->orderBy('quizzes.id')
            ->get()
            ->map(fn (Quiz $q) => (object) [
                'key' => 'q'.$q->id, 'type' => 'quiz', 'title' => $q->title,
                'max' => (float) $q->total_points, 'model' => $q, 'order' => [$q->section_position, 1, $q->id],
            ]);

        return $assignments->concat($quizzes)->sortBy('order')->values();
    }

    /**
     * Cells for the given students: [user_id => ['cells' => [item key => cell], 'total' => float]].
     *
     * @param  Collection<int, object>  $items  from items()
     * @param  Collection<int, int>  $studentIds
     * @return array<int, array{cells: array<string, object>, total: float}>
     */
    public function grades(Collection $items, Collection $studentIds): array
    {
        $assignmentIds = $items->where('type', 'assignment')->map(fn ($i) => $i->model->id);
        $quizItems = $items->where('type', 'quiz');

        // Attempts whose time ran out still count, so finish them first.
        $quizItems->each(fn ($i) => $this->attempts->finishOverdue($i->model));

        $submissions = Submission::whereIn('assignment_id', $assignmentIds)->whereIn('user_id', $studentIds)->get()
            ->keyBy(fn (Submission $s) => $s->assignment_id.'-'.$s->user_id);

        $bestAttempts = QuizAttempt::finished()
            ->whereIn('quiz_id', $quizItems->map(fn ($i) => $i->model->id))
            ->whereIn('user_id', $studentIds)
            ->withExists(['answers as pending' => fn ($q) => $q->whereNull('points_awarded')])
            ->orderByDesc('score')->orderBy('id')
            ->get()
            ->unique(fn (QuizAttempt $a) => $a->quiz_id.'-'.$a->user_id)          // highest score first, so the best one stays
            ->keyBy(fn (QuizAttempt $a) => $a->quiz_id.'-'.$a->user_id);

        $grades = [];
        foreach ($studentIds as $userId) {
            $cells = [];
            foreach ($items as $item) {
                $cells[$item->key] = $item->type === 'assignment'
                    ? $this->assignmentCell($submissions->get($item->model->id.'-'.$userId))
                    : $this->quizCell($bestAttempts->get($item->model->id.'-'.$userId));
            }
            $grades[$userId] = [
                'cells' => $cells,
                'total' => (float) collect($cells)->sum(fn ($c) => $c->score ?? 0),
            ];
        }

        return $grades;
    }

    /** @param Collection<int, object> $items */
    public function maxTotal(Collection $items): float
    {
        return (float) $items->sum('max');
    }

    public static function percent(float $total, float $max): ?float
    {
        return $max > 0 ? round($total / $max * 100, 1) : null;
    }

    protected function assignmentCell(?Submission $submission): object
    {
        return (object) match (true) {
            $submission === null => ['status' => self::STATUS_MISSING, 'score' => null, 'late' => false, 'feedback' => null],
            ! $submission->isGraded() => ['status' => self::STATUS_SUBMITTED, 'score' => null, 'late' => $submission->is_late, 'feedback' => null],
            default => ['status' => self::STATUS_GRADED, 'score' => (float) $submission->score, 'late' => $submission->is_late, 'feedback' => $submission->feedback],
        };
    }

    protected function quizCell(?QuizAttempt $attempt): object
    {
        if ($attempt === null) {
            return (object) ['status' => self::STATUS_MISSING, 'score' => null, 'late' => false, 'feedback' => null];
        }

        return (object) [
            'status' => $attempt->pending ? self::STATUS_PENDING : self::STATUS_GRADED,
            'score' => (float) $attempt->score,
            'late' => false,
            'feedback' => null,
        ];
    }
}
