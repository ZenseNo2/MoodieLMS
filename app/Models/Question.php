<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['course_id', 'type', 'text', 'points'])]
class Question extends Model
{
    public const TYPE_MC = 'mc';
    public const TYPE_TF = 'tf';
    public const TYPE_SHORT = 'short';
    public const TYPE_ESSAY = 'essay';

    protected function casts(): array
    {
        return ['points' => 'decimal:2'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class);
    }

    public function quizzes(): BelongsToMany
    {
        return $this->belongsToMany(Quiz::class, 'quiz_question')->withPivot('position');
    }

    /** Multiple-choice and true/false questions are graded automatically (FR-18). */
    public function isAutoGraded(): bool
    {
        return in_array($this->type, [self::TYPE_MC, self::TYPE_TF], true);
    }
}
