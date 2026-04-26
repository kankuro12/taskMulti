<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskMediaRequest;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class TaskMediaController extends Controller
{
    public function store(StoreTaskMediaRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        $storedMedia = collect($request->file('media', []))
            ->map(function ($file) use ($task) {
                $mediaType = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
                $path = $file->store("task-media/{$task->uuid}", 'public');

                return $task->mediaItems()->create([
                    'disk' => 'public',
                    'path' => $path,
                    'media_type' => $mediaType,
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size' => $file->getSize(),
                    'original_name' => $file->getClientOriginalName(),
                ]);
            })
            ->values()
            ->all();

        return response()->json([
            'media' => collect($storedMedia)->map(fn ($item): array => [
                'uuid' => $item->uuid,
                'media_type' => $item->media_type,
                'mime_type' => $item->mime_type,
                'size' => $item->size,
                'original_name' => $item->original_name,
                'url' => Storage::disk($item->disk)->url($item->path),
                'updated_at' => optional($item->updated_at)->toIso8601String(),
            ])->all(),
        ]);
    }
}
