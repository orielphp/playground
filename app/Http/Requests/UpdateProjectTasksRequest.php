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
     * The FormRequest owns validation, as it always does (ADR-0005), and the
     * relationship repeater adds exactly one key to what an author writes.
     *
     * THE RESERVED KEY NEEDS ITS OWN RULE, and that is the contract worth
     * teaching: `validated()` returns only what was validated, so a ruleset that
     * omits `tasks.*.__key` would hand the boundary rows with every claim
     * stripped, and every existing task would look like a create. It is
     * `nullable` because ABSENCE is how a new row says it is new.
     *
     * `integer` rather than anything looser because this relation's key is one;
     * the boundary re-checks membership regardless, so this rule is the reader's
     * error message rather than the security control.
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
