<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'deadline_at' => ['nullable', 'date'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'status_id' => ['nullable', 'integer', 'exists:task_statuses,id'],
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => ['integer', 'exists:users,id'],
            'checklist' => ['sometimes', 'array'],
            'checklist.*.uuid' => ['nullable', 'uuid'],
            'checklist.*.title' => ['required', 'string', 'max:255'],
            'checklist.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'checklist.*.is_completed' => ['nullable', 'boolean'],
            'finish_all' => ['nullable', 'boolean'],
        ];
    }
}
