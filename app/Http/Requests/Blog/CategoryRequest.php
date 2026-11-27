<?php

namespace App\Http\Requests\Blog;

use App\Models\Blog\PostCategory;
use App\Resources\Blog\CategoryResource;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the category modals' form, for the create and the edit route. */
class CategoryRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make()->schema(CategoryResource::fields());
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        $category = $this->route('category');

        // A key here replaces the field's derived rules, so each entry restates them.
        return [
            'slug' => ['required', 'string', 'max:255', Rule::unique('blog_post_categories', 'slug')->ignore($category instanceof PostCategory ? $category : null)],
            'description' => ['nullable', 'string', 'max:65535'],
        ];
    }
}
