<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The one authority for the whole wizard (ADR-0005, ADR-0041 P1). There is no
 * per-step request class and no per-step endpoint: a step's "next" sends a
 * Precognition validate-only request to THIS route, scoped to that step's field
 * names and their `name.*` wildcards, and the rules outside that scope are never
 * registered on the validator. The real submit runs every rule.
 *
 * Three properties the wizard demo exists to show are visible in these rules.
 *
 * `invites.*` is why a step sends the wildcard as well as the name: a
 * validate-only pattern is matched against each RULE KEY by an anchored regex, so
 * `invites` alone would leave the child rule unrun until the final submit.
 *
 * `different:contact_email` on the LAST step references a field from the FIRST
 * one, and it resolves under scoping because the validator reads the whole
 * request payload rather than only the scoped subset. The rule sits on the later
 * field deliberately: a rule on step one pointing FORWARD would be evaluated
 * while the field it names is still empty, which no amount of scoping can fix.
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
            // ADR-0046: the created team's id is validated by this step's own
            // scope, like any other field on it. The channel adds no rule.
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            // Step two.
            'invites' => ['array', 'max:5'],
            'invites.*' => ['email'],
            // ADR-0043 I1: three-segment rule keys, which the step gate only
            // reaches by sending the child pattern itself.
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
