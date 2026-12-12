<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['course_id', 'user_id', 'body', 'file_path', 'original_name', 'mime', 'file_size', 'is_pinned', 'edited_at'])]
class ChatMessage extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'edited_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }

    public function isImage(): bool
    {
        return $this->hasFile() && str_starts_with((string) $this->mime, 'image/');
    }

    /**
     * Shape sent to the browser, both in page loads and over Reverb.
     * Text is sent raw; the browser escapes it before rendering.
     */
    public function toChatArray(): array
    {
        $this->loadMissing('user');

        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'initials' => $this->user->initials(),
                'avatar_url' => $this->user->avatarUrl(),
                'role' => $this->user->role,
            ],
            'body' => $this->trashed() ? null : $this->body,
            'file' => ($this->hasFile() && ! $this->trashed()) ? [
                'name' => $this->original_name,
                'url' => route('courses.chat.file', [$this->course_id, $this->id]),
                'is_image' => $this->isImage(),
                'size' => $this->file_size,
            ] : null,
            'is_pinned' => $this->is_pinned,
            'is_deleted' => $this->trashed(),
            'edited' => $this->edited_at !== null,
            'created_at' => $this->created_at?->toIso8601String(),
            'time' => $this->created_at?->timezone(config('moodie.display_timezone'))->format('H:i'),
            'date' => $this->created_at?->timezone(config('moodie.display_timezone'))->translatedFormat('j M Y'),
        ];
    }
}
