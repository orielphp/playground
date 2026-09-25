<?php

namespace App\Http\Requests;

use App\Resources\ProjectResource;
use App\Support\StackOptions;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

/**
 * The playground's biggest form (three repeaters, a builder, two relationship selects, two uploads
 * and a per-row conditional), composed from the resource's schema. The schema derives every
 * `required`, every `array|min|max` from `maxItems()`, every `maxLength()`, the `in` of every
 * closed option list, every `rules()`/`nestedRecursiveRules()` entry, the repeaters' per-item
 * rules, and the builder's per-block rules including its `content.*.type` discriminator (stricter
 * than v5's bare `required`).
 *
 * What stays here, each for a reason:
 *
 * - a database question (`exists:users,id`), which no select can know;
 * - an upload token, validated by a rule object the field knows nothing about;
 * - `stack.*`: its select has a static list and an `optionsUrl`, and an open option set derives no
 * whitelist (a list shown only for an empty search would refuse honest input), so the server-side
 * catalogue is named here in full;
 * - a stored format or length ceiling that belongs to the column (`due_date`, `description`,
 * `body`).
 *
 * `name` is both: the field declares `required()`, this class `['required', 'string', 'min:2',
 * 'max:255']`, and the request's key replaces the derived one whole, which is how `min:2` is
 * enforced.
 */
class StoreProjectRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        // Built exactly as the Create and Edit pages build it, through the same
        // two calls, so the rules cannot drift from the rendered form.
        return ProjectResource::prepareForm(ProjectResource::form(Form::make()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            // The override: the field says `required()` only, and this key replaces that entry, so
            // a `min:2` the schema never mentions refuses "X".
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'due_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            // A plain string rule, since the rich editor's state is a string. The ceiling is
            // generous because it counts HTML characters, where v5's length constraints parse the
            // document and measure getText().
            'body' => ['nullable', 'string', 'max:20000'],
            // Async options never create trust: the owner must exist, and every stack member must
            // be in the server-side catalogue, whatever an endpoint offered.
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'reviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'stack.*' => ['string', Rule::in(array_keys(StackOptions::ALL))],
            // The form validates the token, not the file: the file was validated at the upload
            // endpoint before a byte was stored, and this proves the reader was handed this token
            // for this field. `file` or `mimes` here would fail every submit, since the value is a
            // string.
            'brief_path' => ['nullable', new SignedUpload],
            'attachments' => ['array', 'max:3'],
            'attachments.*' => [new SignedUpload],
        ];
    }
}
