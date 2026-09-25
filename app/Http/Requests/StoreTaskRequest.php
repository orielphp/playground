<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The relation manager's store guard. No project_id: the parent comes from the route and the
 * record is created through the relation, so a client-supplied parent id is neither validated nor
 * honoured.
 */
class StoreTaskRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'due_date' => ['nullable', 'date'],
            'done' => ['boolean'],
            // Wildcard item rules inside a relation manager's modal form, which is what makes a
            // per-item error key (`steps_items.1.body`) exist there to be routed.
            'steps_items' => ['array', 'max:4'],
            'steps_items.*.body' => ['required', 'string', 'max:120'],
            'steps_items.*.owner' => ['nullable', 'in:ana,bo'],
        ];
    }
}
