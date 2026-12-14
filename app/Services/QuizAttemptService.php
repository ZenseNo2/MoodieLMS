<?php

namespace App\Services;

use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Rules for taking a quiz (FR-17, FR-18, FR-20):
 *  - a student starts an attempt while the quiz is open and attempts are left; an unfinished attempt is resumed
 *  - answers are saved as the student works (autosave), only for this quiz's questions and options
 *  - the deadline is the earlier of "started + time limit" and the quiz closing time, plus a short grace period
 *  - overdue attempts are finished with the answers saved so far, the next time anyone opens them
 *  - multiple choice and true/false are graded at once; written short answers and essays wait for the lecturer
 */
class QuizAttemptService
{
    /** Why the student cannot start a new attempt right now, or null when they can. */
    public function cannotStartReason(Quiz $quiz, User $user): ?string
    {
        return match (true) {
            ! $quiz->hasOpened() => __('This quiz opens :date.', ['date' => local_time($quiz->open_at)]),
            $quiz->isClosed() => __('This quiz is closed.'),
            ! $quiz->questions()->exists() => __('This quiz has no questions yet.'),
            $quiz->attempts()->where('user_id', $user->id)->count() >= $quiz->max_attempts => __('You have used all your attempts.'),
            default => null,
        };
    }

    /** Start a new attempt, or return the one still in progress. Call cannotStartReason() first. */
    public function start(Quiz $quiz, User $user): QuizAttempt
    {
        return $this->inProgress($quiz, $user) ?? $quiz->attempts()->create([
            'user_id' => $user->id,
            'started_at' => now(),
        ]);
    }

    public function inProgress(Quiz $quiz, User $user): ?QuizAttempt
    {
        $this->finishOverdue($quiz, $user);

        return $quiz->attempts()->inProgress()->where('user_id', $user->id)->latest('id')->first();
    }

    /** Finish attempts whose time ran out (for one student, or everyone when $user is null). */
    public function finishOverdue(Quiz $quiz, ?User $user = null): void
    {
        $quiz->attempts()->inProgress()
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->get()
            ->each(function (QuizAttempt $attempt) use ($quiz) {
                $attempt->setRelation('quiz', $quiz);
                if ($attempt->isOverdue()) {
                    $this->finish($attempt);
                }
            });
    }

    /**
     * The questions in the order this attempt shows them (FR-20). With "shuffle" on, every attempt
     * gets its own order of questions and of multiple-choice options, and the same attempt always
     * gets the same order. True/false keeps True before False.
     *
     * @return Collection<int, Question>
     */
    public function questionsFor(QuizAttempt $attempt): Collection
    {
        $questions = $attempt->quiz->questions()->with('options')->get();

        if (! $attempt->quiz->shuffle) {
            return $questions;
        }

        // Seeded by the attempt id, so reloading the page keeps the order.
        $randomizer = new Randomizer(new Mt19937($attempt->id));

        foreach ($questions as $question) {
            if ($question->type === Question::TYPE_MC) {
                $question->setRelation('options', collect($randomizer->shuffleArray($question->options->all())));
            }
        }

        return collect($randomizer->shuffleArray($questions->all()));
    }

    /**
     * Store answers: [question_id => option_id] for multiple choice and true/false,
     * [question_id => text] for short answer and essay. Anything else is ignored.
     */
    public function saveAnswers(QuizAttempt $attempt, array $answers): void
    {
        $questions = $attempt->quiz->questions()->with('options')->get()->keyBy('id');

        DB::transaction(function () use ($attempt, $answers, $questions) {
            foreach ($answers as $questionId => $value) {
                $question = $questions->get((int) $questionId);
                if (! $question || ! is_scalar($value)) {
                    continue;
                }

                if ($question->hasOptions()) {
                    if (! $question->options->contains('id', (int) $value)) {
                        continue;                    // an option of another question: ignore
                    }
                    $data = ['option_id' => (int) $value, 'answer_text' => null];
                } else {
                    $text = trim((string) $value);
                    $data = ['option_id' => null, 'answer_text' => $text === '' ? null : mb_substr($text, 0, 20000)];
                }

                AttemptAnswer::updateOrCreate(['attempt_id' => $attempt->id, 'question_id' => $question->id], $data);
            }
        });
    }

    /** Hand in the attempt and grade what can be graded automatically (FR-18). */
    public function finish(QuizAttempt $attempt): void
    {
        if ($attempt->isFinished()) {
            return;
        }

        DB::transaction(function () use ($attempt) {
            $answers = $attempt->answers()->get()->keyBy('question_id');

            foreach ($attempt->quiz->questions()->with('options')->get() as $question) {
                $answer = $answers->get($question->id)
                    ?? new AttemptAnswer(['attempt_id' => $attempt->id, 'question_id' => $question->id]);

                if ($question->isAutoGraded()) {
                    $right = $answer->option_id && $question->options->firstWhere('id', $answer->option_id)?->is_correct;
                    $answer->points_awarded = $right ? $question->points : 0;
                } else {
                    // Nothing written scores 0 straight away; a written answer waits for the lecturer (FR-19).
                    $answer->points_awarded = filled($answer->answer_text) ? null : 0;
                }

                $answer->save();
            }

            // An attempt closed after its deadline is recorded as finished at the deadline.
            $deadline = $attempt->deadline();
            $attempt->finished_at = $deadline && now()->greaterThan($deadline) ? $deadline : now();
            $attempt->save();

            $this->recalculate($attempt);
        });

        activity('quiz.finished', $attempt, 'Finished '.$attempt->quiz->title, $attempt->user_id);
    }

    /** Score = points awarded so far. Called again after the lecturer grades written answers. */
    public function recalculate(QuizAttempt $attempt): void
    {
        $attempt->update(['score' => (float) $attempt->answers()->sum('points_awarded')]);
    }
}
