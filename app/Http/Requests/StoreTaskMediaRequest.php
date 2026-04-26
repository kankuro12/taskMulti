<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreTaskMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task !== null && $this->user()?->can('update', $task);
    }

    public function rules(): array
    {
        return [
            'media' => ['required', 'array', 'min:1'],
            'media.*' => [
                'required',
                File::types([
                    'jpg',
                    'jpeg',
                    'png',
                    'webp',
                    'gif',
                    'bmp',
                    'heic',
                    'heif',
                    'mp4',
                    'mov',
                    'webm',
                    'mkv',
                    'avi',
                ])->max('100mb'),
            ],
        ];
    }
}
