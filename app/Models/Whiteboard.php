<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One shared board per course (FR-33 to FR-35). Member B builds the UI.
 * canvas_json holds Fabric.js canvas.toJSON() output; tag each object with user_id.
 */
#[Fillable(['course_id', 'canvas_json', 'is_locked', 'updated_by'])]
class Whiteboard extends Model
{
    protected function casts(): array
    {
        return ['is_locked' => 'boolean'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
