<?php

use App\Models\Shop\Customer;

// The order form's inline "Create customer": the demo's unique() email refuses one a customer already has.
it('refuses a new customer whose email another customer has, and creates one with a fresh email', function () {
    Customer::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/shop/orders/options/customer_id', ['name' => 'Grace', 'email' => 'taken@example.com', '_oriel_option_token' => 'token-one'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'The email address has already been taken.']);
    $this->postJson('/shop/orders/options/customer_id', ['name' => 'Grace', 'email' => 'grace@example.com', '_oriel_option_token' => 'token-two'])->assertRedirect();

    expect(Customer::query()->where('email', 'grace@example.com')->exists())->toBeTrue();
});
