<?php

namespace App\Http\Requests\Shop;

use Override;

/** The customer payments manager's create modal: the order the payment belongs to, which the framework then checks is the customer's. */
class CustomerPaymentRequest extends PaymentRequest
{
    #[Override]
    public function rules(): array
    {
        return ['order_id' => ['required', 'integer'], ...parent::rules()];
    }
}
