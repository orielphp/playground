<?php

namespace App\Http\Requests\Blog;

use App\Resources\Blog\PostResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

/** Composed from the post form, for the create and the edit page. */
class PostRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return PostResource::prepareForm(PostResource::form(Form::make()->adoptRequestContext($this)));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            'content' => ['required', 'string', 'max:65535'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'image' => ['nullable', new SignedUpload],
        ];
    }
}
