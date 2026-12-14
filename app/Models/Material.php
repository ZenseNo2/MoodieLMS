<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['section_id', 'type', 'title', 'file_path', 'original_name', 'url', 'body', 'position'])]
class Material extends Model
{
    public const TYPE_FILE = 'file';
    public const TYPE_LINK = 'link';
    public const TYPE_PAGE = 'page';

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** YouTube video id when this is a link to a YouTube video, for the embedded player (FR-12). */
    public function youtubeId(): ?string
    {
        if ($this->type !== self::TYPE_LINK || ! $this->url) {
            return null;
        }

        $pattern = '~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~';

        return preg_match($pattern, $this->url, $m) ? $m[1] : null;
    }

    /** Text page body as safe HTML: user HTML is stripped and javascript: links are dropped (FR-13). */
    public function bodyHtml(): string
    {
        return (string) Str::markdown($this->body ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
