<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One FormRequest for both transports: the non-navigating save sends the same body a submit sends,
 * so the rules cannot differ between paths. `authorize()` returns true because who may write is
 * answered by the form's authorizeSaveUsing() closure inside validateSave(), so the check travels
 * with the schema that drew the affordance.
 */
class WorkspaceSettingFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `sometimes` throughout, because a save is not always a whole form: a body from a client that
     * legitimately hid a field omits it, and an omitted field is not a failed one. `saved_at` has
     * no rule: it is the server's answer, disabled, and dropped by the boundary before anything is
     * written.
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
