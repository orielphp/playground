<?php

namespace App\Http\Requests\Shop;

use App\Enums\CurrencyCode;
use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The order payments manager's create and edit modals. */
class PaymentRequest extends FormRequest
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
            'reference' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,6}(\.\d{0,2})?$/'],
            'currency' => ['required', Rule::enum(CurrencyCode::class)],
            'provider' => ['required', 'in:stripe,paypal'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ];
    }
}
