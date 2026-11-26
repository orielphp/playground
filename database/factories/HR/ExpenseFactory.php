<?php

namespace Database\Factories\HR;

use App\Enums\HR\ExpenseCategory;
use App\Enums\HR\ExpenseStatus;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft with no lines, so its total is zero until lines are added.
 *
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'expense_number' => sprintf('EXP-%06d', $this->faker->unique()->numberBetween(1, 999_999)),
            'status' => ExpenseStatus::Draft,
            'category' => ExpenseCategory::Travel,
            'description' => $this->faker->sentence(),
            'total_amount' => 0,
            'currency' => 'USD',
        ];
    }
}
