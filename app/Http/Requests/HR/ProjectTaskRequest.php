<?php

namespace App\Http\Requests\HR;

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The project tasks manager's create and edit modals; the project comes from the relation, never the payload. */
class ProjectTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'assigned_to' => ['nullable', 'integer', Rule::exists(Employee::class, 'id')->withoutTrashed()],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:99999.9'],
            'due_date' => ['nullable', 'date'],
        ];
    }
}
