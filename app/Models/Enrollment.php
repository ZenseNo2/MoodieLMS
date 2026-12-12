<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['course_id', 'user_id', 'role_in_course', 'enrolled_at'])]
class Enrollment extends Model
{
    public const ROLE_LECTURER = 'lecturer';
    public const ROLE_STUDENT = 'student';

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
