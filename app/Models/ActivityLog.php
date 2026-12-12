<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * FR-30. Write entries with the activity() helper, e.g.
 *   activity('submission.created', $submission, 'Submitted Tugas 1');
 */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'description', 'ip_address', 'user_agent', 'created_at'])]
#[WithoutTimestamps]
class ActivityLog extends Model
{
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
