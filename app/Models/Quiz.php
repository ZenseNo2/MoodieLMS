<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['section_id', 'title', 'description', 'time_limit_min', 'open_at', 'close_at', 'max_attempts', 'shuffle'])]
class Quiz extends Model
{
    public const MAX_ATTEMPTS = 10;

    public const MAX_TIME_LIMIT_MIN = 600;

    protected function casts(): array
    {
        return [
            'open_at' => 'datetime',
            'close_at' => 'datetime',
            'shuffle' => 'boolean',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'quiz_question')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    // ---- Availability (FR-20) ------------------------------------------------

    public function hasOpened(): bool
    {
        return $this->open_at === null || $this->open_at->isPast();
    }

    public function isClosed(): bool
    {
        return $this->close_at !== null && $this->close_at->isPast();
    }

    /** Students can start an attempt now. */
    public function isAvailable(): bool
    {
        return $this->hasOpened() && ! $this->isClosed();
    }

    /** Short label for lists: "Opens …", "Closes …", "Closed" or "Always open". */
    public function timingLabel(): string
    {
        return match (true) {
            ! $this->hasOpened() => __('Opens :date', ['date' => local_time($this->open_at)]),
            $this->isClosed() => __('Closed :date', ['date' => local_time($this->close_at)]),
            $this->close_at !== null => __('Closes :date', ['date' => local_time($this->close_at)]),
            default => __('Always open'),
        };
    }

    /** Once someone has attempted the quiz its questions are fixed, so every score means the same thing. */
    public function hasAttempts(): bool
    {
        return $this->attempts()->exists();
    }

    public function totalPoints(): float
    {
        return (float) $this->questions()->sum('points');
    }
}
