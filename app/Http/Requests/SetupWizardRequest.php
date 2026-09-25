<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The one authority for the whole wizard. A step's Next sends a Precognition validate-only request
 * to this route, scoped to that step's field names and their `name.*` wildcards; rules outside the
 * scope are never registered. The real submit runs every rule.
 *
 * `invites.*` is why a step sends the wildcard too: a pattern is matched against each rule key by
 * an anchored regex, so `invites` alone would leave the child rule unrun until the final submit.
 *
 * `different:contact_email` on the last step references the first step's field, and it resolves
 * under scoping because the validator reads the whole payload. It sits on the later field because
 * a rule pointing forward would be evaluated while its target is still empty.
 */
class SetupWizardRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            // Step one.
            'project' => ['required', 'string', 'min:2'],
            'contact_email' => ['required', 'email'],
            // The created team's id is validated by this step's own scope like any other field.
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            // Step two.
            'invites' => ['array', 'max:5'],
            'invites.*' => ['email'],
            // Three-segment rule keys, which the step gate reaches only by sending the child
            // pattern.
            'tasks' => ['array', 'max:3'],
            'tasks.*.name' => ['required', 'string', 'min:3'],
            // Step three.
            'owner_email' => ['required', 'email', 'different:contact_email'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'owner_email.different' => 'The owner must be someone other than the contact.',
            'confirm.accepted' => 'Confirm the details before creating the project.',
        ];
    }
}
