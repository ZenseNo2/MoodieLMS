<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
