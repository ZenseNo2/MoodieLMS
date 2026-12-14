<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['quiz_id', 'user_id', 'started_at', 'finished_at', 'score'])]
class QuizAttempt extends Model
{
    /** Answers that arrive this many seconds after the deadline still count (slow networks). */
    public const GRACE_SECONDS = 30;

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'score' => 'decimal:2',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'attempt_id');
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereNotNull('finished_at');
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->whereNull('finished_at');
    }

    // ---- Time (FR-17) ----------------------------------------------------------

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /** The earlier of "started + time limit" and the quiz closing time; null when neither is set. */
    public function deadline(): ?CarbonInterface
    {
        $quiz = $this->quiz;
        $byLimit = $quiz->time_limit_min ? $this->started_at->copy()->addMinutes($quiz->time_limit_min) : null;

        return collect([$byLimit, $quiz->close_at])->filter()->sort()->first();
    }

    public function secondsLeft(): ?int
    {
        $deadline = $this->deadline();

        return $deadline ? max(0, (int) now()->diffInSeconds($deadline, false)) : null;
    }

    /** Past the deadline and the grace period: new answers are no longer accepted. */
    public function isOverdue(): bool
    {
        $deadline = $this->deadline();

        return $deadline !== null && now()->greaterThan($deadline->copy()->addSeconds(self::GRACE_SECONDS));
    }

    // ---- Grading (FR-18, FR-19) ----------------------------------------------------

    /** Short-answer or essay answers that the lecturer still has to grade. */
    public function needsGrading(): bool
    {
        return $this->isFinished() && $this->answers()->whereNull('points_awarded')->exists();
    }
}
