<?php

namespace App\Http\Requests;

use App\Resources\ProjectResource;
use App\Support\StackOptions;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

/**
 * ADR-0073 on the biggest form in the playground: three repeaters, a builder, two
 * relationship selects, two upload fields and a per-row conditional, composed from
 * the resource's own schema.
 *
 * WHAT THE SCHEMA NOW DERIVES, and so is no longer written here: every
 * `required`, every `array|min|max` from a `maxItems()`, every length from a
 * `maxLength()`, the `in` whitelist of every CLOSED option list, every rule the
 * fields declare with `rules()`/`nestedRecursiveRules()`, the per-item rules of
 * all three repeaters, and the builder's per-block rules INCLUDING its
 * `content.*.type` discriminator (`Builder::itemRules()`, stricter than v5's bare
 * `required` because it also names the declared block types).
 *
 * WHAT IS STILL THIS CLASS'S WORD is everything below, and each entry is here for
 * a reason a reader can check:
 *
 * - a DATABASE question (`exists:users,id`) is not something a select can know;
 * - an upload TOKEN is validated by a rule object the field knows nothing about
 *   (ADR-0042);
 * - `stack.*` is the ADR-0031 security pin. Its select carries a static list AND
 *   an `optionsUrl`, and an open option set derives NO whitelist
 *   (`Select::optionValuesForValidation()` returns null when `optionsUrl`, a
 *   search closure or a relationship is set), because a list that only shows when
 *   the search box is empty would otherwise refuse honest input. So the
 *   server-side catalogue is named here, in full;
 * - a stored FORMAT or a length ceiling that belongs to the COLUMN rather than to
 *   the control (`due_date`, `description`, `body`).
 *
 * And `name` is deliberately BOTH: the field declares `required()`, this class
 * declares `['required', 'string', 'min:2', 'max:255']`, and the request's key
 * REPLACES the derived one whole. It is the demo of the merge direction, and the
 * `min:2` is only enforceable because of it.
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
            // THE OVERRIDE. The field says `required()` and nothing else; this key
            // replaces that derived entry entirely, which is how a `min:2` the
            // schema never mentions still refuses "X".
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'due_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            // ADR-0057. A plain string rule, because the state IS a string: the
            // rich editor is a text field and the FormRequest sees exactly what
            // the column stores. The ceiling is generous because this counts HTML
            // characters rather than the plain text inside them, which is the one
            // real difference from Filament v5, whose own length constraints parse
            // the document and measure getText() instead.
            'body' => ['nullable', 'string', 'max:20000'],
            // The ADR-0031 security stance, pinned: async options never create
            // trust. The owner must exist, and every stack member must be in
            // the server-side catalogue, no matter what any endpoint offered.
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'reviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'stack.*' => ['string', Rule::in(array_keys(StackOptions::ALL))],
            // ADR-0042: the FORM validates the TOKEN, not the file. The file was
            // validated at the upload endpoint before a byte was stored, and by
            // the time this runs it is long since on disk; what this has to
            // prove is that the reader was handed this token for this field.
            // Writing `file` or `mimes` here would fail on every submit, because
            // the submitted value is a string.
            'brief_path' => ['nullable', new SignedUpload],
            'attachments' => ['array', 'max:3'],
            'attachments.*' => [new SignedUpload],
        ];
    }
}
