<?php

namespace App\Http\Requests;

use App\Support\StackOptions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

class StoreProjectRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'status' => ['required', 'in:planned,active,done'],
            'due_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'tags' => ['array', 'max:8'],
            'tags.*' => ['string', 'max:50'],
            // The ADR-0031 security stance, pinned: async options never create
            // trust. The owner must exist, and every stack member must be in
            // the server-side catalogue, no matter what any endpoint offered.
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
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
        ];
    }
}
