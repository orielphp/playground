<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

class UpdateProjectTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The relationship repeater adds exactly one key to what an author writes. The reserved key
     * needs its own rule: `validated()` returns only what was validated, so omitting
     * `tasks.*.__key` would strip every claim and make every existing task look like a create.
     * `nullable`, because absence is how a new row says it is new; `integer`, because this
     * relation's key is one. The boundary re-checks membership, so this rule is the reader's error
     * message, not the security control.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tasks' => ['present', 'array'],
            'tasks.*.'.Repeater::RECORD_KEY => ['nullable', 'integer'],
            'tasks.*.title' => ['required', 'string', 'max:120'],
        ];
    }
}
