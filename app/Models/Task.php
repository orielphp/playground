<?php

namespace App\Models;

use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A project's child record, the ADR-0037 relation-manager demo.
 */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * ADR-0043's repeater needs a flat top-level state key to bind to, the same
     * reason Project exposes checklist_items: `steps.rows` would submit as a
     * path Laravel reads as neither an array element nor a field.
     *
     * @var list<string>
     */
    protected $appends = ['steps_items'];

    /**
     * @return Attribute<list<array<string, mixed>>, array<string, mixed>>
     */
    protected function stepsItems(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $steps = $this->getAttribute('steps');

                /** @var list<array<string, mixed>> $rows */
                $rows = is_array($steps)
                    ? array_values(array_filter($steps, static fn (mixed $row): bool => is_array($row)))
                    : [];

                return $rows;
            },
            // The raw column value, so the 'array' cast applies once on the way
            // back out rather than encoding an already-encoded string.
            set: fn (array $value): array => ['steps' => json_encode(array_values($value))],
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'done' => 'boolean',
            'steps' => 'array',
            'due_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * ADR-0092's demo relation: a task can be assigned to a user or to a team,
     * and the reader picks which KIND before picking which one. This is the
     * side of a morph where nothing else can fill the type in.
     *
     * @return MorphTo<Model, $this>
     */
    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }
}
