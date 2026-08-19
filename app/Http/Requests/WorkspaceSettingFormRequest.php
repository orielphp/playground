<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * ONE FormRequest for BOTH transports (ADR-0068 D1).
 *
 * This is the composition claim made concrete. The non-navigating save sends the
 * same body a submit sends, so it resolves the same FormRequest, so the rules
 * cannot be right on one path and wrong on the other. There is no second rule set
 * anywhere for the save, and the absence is the point.
 *
 * `authorize()` returns true deliberately: WHO may write is not this class's
 * question here. It is answered by the form's own authorizeSaveUsing() closure
 * inside validateSave(), so the check travels with the schema that drew the
 * affordance rather than with the route (ADR-0068 D3).
 */
class WorkspaceSettingFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `sometimes` throughout, because a save is not always a whole form: a toggle
     * that commits on change sends every rendered field, but a body assembled by a
     * client that has legitimately hidden a field (the ADR-0048 filter) omits it,
     * and an omitted field is not a failed one.
     *
     * `saved_at` carries no rule at all. It is the server's own answer, it is
     * disabled, and the boundary drops it before anything is written, so validating
     * it would be validating a value that can never be persisted.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notifications_enabled' => ['sometimes', 'boolean'],
            'visibility' => ['sometimes', 'in:private,team,public'],
            'seat_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
        ];
    }
}
