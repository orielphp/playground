<?php

namespace App\Http\Requests\Blog;

use App\Models\Blog\Author;
use App\Resources\Blog\AuthorResource;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the author modals' form, for the create and the edit route. */
class AuthorRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make()->schema(AuthorResource::fields());
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        $author = $this->route('author');

        // A key here replaces the field's derived rules, so each entry restates them.
        return [
            'email' => ['required', 'string', 'max:255', 'email', Rule::unique('blog_authors', 'email')->ignore($author instanceof Author ? $author : null)],
            'bio' => ['nullable', 'string', 'max:65535'],
        ];
    }
}
