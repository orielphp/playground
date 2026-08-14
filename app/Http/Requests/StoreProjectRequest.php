<?php

namespace App\Http\Requests;

use App\Support\StackOptions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * NestedRules is in the union because Rule::forEach() returns one (the
     * per-block rules for the ADR-0043 Builder below). It implements
     * CompilableRules rather than ValidationRule, so it is genuinely a third kind
     * of value this method returns rather than a special case of the other two.
     *
     * @return array<string, ValidationRule|NestedRules|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'status' => ['required', 'in:planned,active,done'],
            'due_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            // ADR-0057. A plain string rule, because the state IS a string: the
            // rich editor is a text field and the FormRequest sees exactly what
            // the column stores. The ceiling is generous because this counts HTML
            // characters rather than the plain text inside them, which is the one
            // real difference from Filament v5, whose own length constraints parse
            // the document and measure getText() instead.
            'body' => ['nullable', 'string', 'max:20000'],
            'tags' => ['array', 'max:8'],
            'tags.*' => ['string', 'max:50'],
            // The ADR-0031 security stance, pinned: async options never create
            // trust. The owner must exist, and every stack member must be in
            // the server-side catalogue, no matter what any endpoint offered.
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'reviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'stack' => ['array', 'max:10'],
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
            // ADR-0043: wildcard item rules, which is what makes a per-item error
            // key (`checklist_items.1.label`) exist to be routed at all.
            'checklist_items' => ['array', 'max:6'],
            'checklist_items.*.label' => ['required', 'string', 'max:120'],
            'checklist_items.*.state' => ['required', 'in:Todo,In progress,Done'],
            // ADR-0063 (ADR-0062 D5). A KeyValue inside a repeater item: the
            // submitted value is an OBJECT at `checklist_items.0.meta`, so its
            // rules address the map and then its members, which is two levels of
            // nesting below the field's own name. Filament nests this nowhere in
            // its own suite, so the shape is Oriel's to define.
            'checklist_items.*.meta' => ['array', 'max:4'],
            'checklist_items.*.meta.*' => ['string', 'max:60'],

            // ADR-0064 D1. THE rule shape a simple() repeater asks of an app:
            // the submitted value is a FLAT list of scalars, so the wildcard
            // addresses the values themselves — `attendee_emails.*` with no
            // trailing segment, which is also exactly the template field's own
            // wire name.
            'attendee_emails' => ['array', 'max:5'],
            'attendee_emails.*' => ['required', 'email', 'max:120'],

            // ADR-0064 D2. table() is presentation only, so these are ordinary
            // keyed item rules — indistinguishable from the checklist's above,
            // which is the submit-neutrality contract seen from the rules side.
            'budget_lines' => ['array', 'max:8'],
            'budget_lines.*.item' => ['required', 'string', 'max:120'],
            'budget_lines.*.kind' => ['nullable', 'in:material,service,note'],
            'budget_lines.*.amount' => ['nullable', 'numeric'],

            // ADR-0043 B1. The heterogeneous case: a block's rules depend on its
            // own `type`, not on its position, so a flat wildcard ruleset cannot
            // express them. Rule::forEach hands the closure each item, and the
            // rules it returns are scoped to that item, so `content.2.data.body`
            // is only ever required of a paragraph.
            //
            // Note what is NOT here from Filament: v5's Builder injects a
            // `content.*.type` required rule itself. Oriel does not, because
            // ADR-0005 makes this class the only place rules come from, so the
            // type key is written out below like any other.
            //
            // sometimes() is the trap to avoid for this shape. Its condition
            // callback receives the path with its LAST segment stripped, which
            // resolves `content.N.data`, and `type` sits beside `data` rather than
            // inside it, so the condition never fires and the rule silently never
            // runs.
            'content' => ['array', 'max:6'],
            'content.*.type' => ['required', 'string', Rule::in(['heading', 'paragraph', 'quote'])],
            'content.*' => Rule::forEach(fn (mixed $block): array => match (is_array($block) ? ($block['type'] ?? null) : null) {
                'heading' => [
                    'data.text' => ['required', 'string', 'max:120'],
                    'data.level' => ['required', 'in:2,3,4'],
                ],
                'paragraph' => [
                    'data.body' => ['required', 'string', 'max:2000'],
                ],
                'quote' => [
                    'data.quote' => ['required', 'string', 'max:500'],
                    'data.sources' => ['array'],
                ],
                default => [],
            }),
        ];
    }
}
