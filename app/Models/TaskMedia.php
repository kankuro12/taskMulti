<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid',
    'task_id',
    'disk',
    'path',
    'media_type',
    'mime_type',
    'size',
    'original_name',
])]
class TaskMedia extends Model
{
    /** @use HasFactory<\Database\Factories\TaskMediaFactory> */
    use HasFactory, HasUuid;

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
