<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['model_type', 'record_uuid', 'deleted_at'])]
class DeletedRecord extends Model
{
    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }
}
