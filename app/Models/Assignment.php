<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['section_id', 'title', 'instructions', 'open_at', 'due_at', 'max_score', 'allowed_types'])]
class Assignment extends Model
{
    protected function casts(): array
    {
        return [
            'open_at' => 'datetime',
            'due_at' => 'datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    // ---- Status (FR-14) ------------------------------------------------------

    /** Students can see and submit once the open time has passed (or when there is none). */
    public function hasOpened(): bool
    {
        return $this->open_at === null || $this->open_at->isPast();
    }

    public function isPastDue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }

    /**
     * File extensions students may upload. Empty `allowed_types` means every type in config('moodie.assignments.file_types').
     *
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        $chosen = array_values(array_filter(explode(',', (string) $this->allowed_types)));

        return $chosen ?: config('moodie.assignments.file_types');
    }

    /** Extensions for the upload rule: allowing .jpg also accepts .jpeg. */
    public function uploadExtensions(): array
    {
        $extensions = $this->allowedExtensions();

        return in_array('jpg', $extensions, true) ? [...$extensions, 'jpeg'] : $extensions;
    }

    public function submissionFor(User $user): ?Submission
    {
        return $this->submissions()->where('user_id', $user->id)->first();
    }

    /** Short label for lists: "Opens …", "Due …" or "No due date". */
    public function timingLabel(): string
    {
        if (! $this->hasOpened()) {
            return __('Opens :date', ['date' => local_time($this->open_at)]);
        }

        return $this->due_at ? __('Due :date', ['date' => local_time($this->due_at)]) : __('No due date');
    }
}
