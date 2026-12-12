<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable(['code', 'name', 'description', 'semester', 'enrollment_key', 'cover_path', 'is_visible', 'archived_at', 'created_by'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    // ---- Membership --------------------------------------------------------

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments')
            ->withPivot(['role_in_course', 'enrolled_at'])
            ->withTimestamps();
    }

    public function lecturers(): BelongsToMany
    {
        return $this->members()->wherePivot('role_in_course', Enrollment::ROLE_LECTURER);
    }

    public function students(): BelongsToMany
    {
        return $this->members()->wherePivot('role_in_course', Enrollment::ROLE_STUDENT);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** True when the user is enrolled (as lecturer or student). Admins are not members by default. */
    public function hasMember(User $user): bool
    {
        return $this->enrollments()->where('user_id', $user->id)->exists();
    }

    public function hasLecturer(User $user): bool
    {
        return $this->enrollments()
            ->where('user_id', $user->id)
            ->where('role_in_course', Enrollment::ROLE_LECTURER)
            ->exists();
    }

    /** Admin, or a lecturer of this course: may manage content, moderate chat and the whiteboard. */
    public function canBeManagedBy(User $user): bool
    {
        return $user->isAdmin() || $this->hasLecturer($user);
    }

    /** Admin, or anyone enrolled: may view the course, its chat and whiteboard. */
    public function canBeAccessedBy(User $user): bool
    {
        return $user->isAdmin() || $this->hasMember($user);
    }

    // ---- Content -----------------------------------------------------------

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position');
    }

    public function assignments(): HasManyThrough
    {
        return $this->hasManyThrough(Assignment::class, Section::class);
    }

    public function quizzes(): HasManyThrough
    {
        return $this->hasManyThrough(Quiz::class, Section::class);
    }

    public function materials(): HasManyThrough
    {
        return $this->hasManyThrough(Material::class, Section::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class)->latest();
    }

    public function forumPosts(): HasMany
    {
        return $this->hasMany(ForumPost::class);
    }

    public function whiteboard(): HasOne
    {
        return $this->hasOne(Whiteboard::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    // ---- Scopes & helpers --------------------------------------------------

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true)->whereNull('archived_at');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** Messages in this course's chat that the user has not read yet (FR-38). */
    public function unreadChatCountFor(User $user): int
    {
        $lastRead = ChatRead::where('course_id', $this->id)->where('user_id', $user->id)->value('last_read_message_id') ?? 0;

        return $this->chatMessages()
            ->where('id', '>', $lastRead)
            ->where('user_id', '!=', $user->id)
            ->count();
    }
}
