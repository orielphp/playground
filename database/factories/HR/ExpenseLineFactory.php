<?php

namespace Database\Factories\HR;

use App\Models\HR\Expense;
use App\Models\HR\ExpenseLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A line whose amount is its quantity at its unit price.
 *
 * @extends Factory<ExpenseLine>
 */
class ExpenseLineFactory extends Factory
{
    protected $model = ExpenseLine::class;

    public function definition(): array
    {
        $quantity = $this->faker->numberBetween(1, 5);
        $unitPrice = $this->faker->randomFloat(2, 10, 500);

        return [
            'expense_id' => Expense::factory(),
            'description' => 'Taxi fare',
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'amount' => round($quantity * $unitPrice, 2),
            'date' => now()->toDateString(),
        ];
    }
}
