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

    public const TYPES = [self::TYPE_MC, self::TYPE_TF, self::TYPE_SHORT, self::TYPE_ESSAY];

    /** Option texts for true/false questions; shown translated (FR-21). */
    public const TRUE_TEXT = 'True';

    public const FALSE_TEXT = 'False';

    public const MAX_OPTIONS = 6;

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
        return $this->hasMany(QuestionOption::class)->orderBy('id');
    }

    public function quizzes(): BelongsToMany
    {
        return $this->belongsToMany(Quiz::class, 'quiz_question')->withPivot('position');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }

    /** Multiple-choice and true/false questions are graded automatically (FR-18). */
    public function isAutoGraded(): bool
    {
        return in_array($this->type, [self::TYPE_MC, self::TYPE_TF], true);
    }

    public function hasOptions(): bool
    {
        return $this->isAutoGraded();
    }

    /**
     * Once a student has answered it, changing the question would change their score,
     * so it is locked. Lecturers duplicate it instead.
     */
    public function isLocked(): bool
    {
        return $this->answers()->exists();
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->type] ?? $this->type;
    }

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_MC => __('Multiple choice'),
            self::TYPE_TF => __('True/false'),
            self::TYPE_SHORT => __('Short answer'),
            self::TYPE_ESSAY => __('Essay'),
        ];
    }

    /** Option text as shown to people: "True"/"False" follow the interface language. */
    public static function optionLabel(QuestionOption $option): string
    {
        return in_array($option->text, [self::TRUE_TEXT, self::FALSE_TEXT], true) ? __($option->text) : $option->text;
    }
}
