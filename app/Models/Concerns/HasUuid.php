<?php

namespace App\Models\Concerns;

trait HasUuid
{
    protected static function bootHasUuid(): void
    {
        static::creating(function ($model): void {
            if (blank($model->uuid)) {
                $model->uuid = (string) str()->uuid();
            }
        });
    }
}
