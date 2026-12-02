<?php

namespace App\Models\HR;

use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskPriority;
use Carbon\CarbonImmutable;
use Database\Factories\HR\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property ProjectStatus $status
 * @property TaskPriority $priority
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'hr_projects';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'priority' => TaskPriority::class,
            'budget' => 'decimal:2',
            'spent' => 'decimal:2',
            'estimated_hours' => 'decimal:1',
            'actual_hours' => 'decimal:1',
            'start_date' => 'date',
            'end_date' => 'date',
            'plan' => 'array',
        ];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<Timesheet, $this> */
    public function timesheets(): HasMany
    {
        return $this->hasMany(Timesheet::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
