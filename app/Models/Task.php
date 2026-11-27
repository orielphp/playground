<?php

namespace App\Models;

use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A project's child record, managed by TasksRelationManager.
 *
 * @property-read Project $project
 */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * A flat top-level state key for the repeater, as Project's checklist_items: `steps.rows`
     * would submit as a path Laravel reads as neither an array element nor a field.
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
     * A task is assigned to a user or a team, and the reader picks which kind before which one:
     * the side of a morph where nothing else fills the type in.
     *
     * @return MorphTo<Model, $this>
     */
    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * A task's labels, through the same `labelables` table a project's use, which the table-select
     * demo's multiple select syncs.
     *
     * @return MorphToMany<Label, $this>
     */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(Label::class, 'labelable')->withPivot('note');
    }
}
