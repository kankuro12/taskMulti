<?php

namespace App\Models\Concerns;

use App\Models\DeletedRecord;

trait TracksDeletion
{
    protected static function bootTracksDeletion(): void
    {
        static::deleted(function ($model): void {
            if (blank($model->uuid)) {
                return;
            }

            DeletedRecord::query()->updateOrCreate(
                [
                    'model_type' => $model::class,
                    'record_uuid' => $model->uuid,
                ],
                [
                    'deleted_at' => now(),
                ],
            );
        });
    }
}
