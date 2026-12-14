<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['assignment_id', 'user_id', 'file_path', 'original_name', 'text', 'submitted_at', 'is_late', 'score', 'feedback', 'graded_by', 'graded_at'])]
class Submission extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
            'is_late' => 'boolean',
            'score' => 'decimal:2',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }

    /** Graded work is final: the student can no longer replace it (FR-15, FR-16). */
    public function isGraded(): bool
    {
        return $this->graded_at !== null;
    }

    /** Students may resubmit until the due date, as long as it is not graded yet (FR-15). */
    public function canBeReplaced(): bool
    {
        return ! $this->isGraded() && ! $this->assignment->isPastDue();
    }
}
