<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search'       => 'nullable|string|max:255',
            'sort'         => 'nullable|in:due_date,created_at',
            'order'        => 'nullable|in:asc,desc',
            'per_page'     => 'nullable|integer|min:1|max:100',
            'page'         => 'nullable|integer|min:1',
            'status'       => ['nullable', Rule::enum(TaskStatus::class)],
            'priority'     => ['nullable', Rule::enum(TaskPriority::class)],
            'category'     => 'nullable|string|max:100',
            'due_from'     => 'nullable|date',
            'due_to'       => 'nullable|date|after_or_equal:due_from',
        ];
    }
}
