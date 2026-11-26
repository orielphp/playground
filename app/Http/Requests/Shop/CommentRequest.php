<?php

namespace App\Http\Requests\Shop;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The product comments manager's create and edit modals. */
class CommentRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'customer_id' => ['required', 'integer', 'exists:shop_customers,id'],
            'is_visible' => ['boolean'],
            'content' => ['required', 'string', 'max:20000'],
        ];
    }
}
