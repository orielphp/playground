<?php

namespace Database\Factories\HR;

use App\Enums\HR\LeaveStatus;
use App\Enums\HR\LeaveType;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A pending request for a span in the future, its days the span as the demo's form counts it.
 *
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    protected $model = LeaveRequest::class;

    public function definition(): array
    {
        $start = now()->addDays($this->faker->numberBetween(7, 60))->startOfDay();
        $days = [1, 2, 3, 5][$this->faker->numberBetween(0, 3)];

        return [
            'employee_id' => Employee::factory(),
            'type' => LeaveType::Annual,
            'status' => LeaveStatus::Pending,
            'start_date' => $start->toDateString(),
            'end_date' => $start->addDays($days - 1)->toDateString(),
            'days_requested' => $days,
            'reason' => $this->faker->sentence(),
        ];
    }
}
