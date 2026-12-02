<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    // Projects is the richest table here, so the trashed filter, row presets and bulk twins land
    // where there is most to show them against.
    use SoftDeletes;

    protected $guarded = [];

    /**
     * A form field's name is a flat state key, so `checklist.items` would submit as a literal
     * dotted key. The appended accessor gives Form::fill() a top-level `checklist_items` and the
     * mutator a place to write it back, so one JSON column is read by the infolist's
     * RepeatableEntry and written by the form's Repeater.
     *
     * @var list<string>
     */
    protected $appends = ['checklist_items', 'attendee_emails', 'budget_lines'];

    /**
     * @return Attribute<list<array<string, mixed>>, array<string, mixed>>
     */
    protected function checklistItems(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $items = $this->checklistArray()['items'] ?? null;

                /** @var list<array<string, mixed>> $rows */
                $rows = is_array($items)
                    ? array_values(array_filter($items, static fn (mixed $row): bool => is_array($row)))
                    : [];

                return $rows;
            },
            // Returns the RAW column value so the 'array' cast applies once, on
            // the way back out, rather than encoding an already-encoded string.
            set: fn (array $value): array => ['checklist' => json_encode([
                ...$this->checklistArray(),
                'items' => array_values($value),
            ])],
        );
    }

    /**
     * The simple() repeater's value: a flat list of scalars, that mode's stored shape, on another
     * key of the checklist JSON column through the same accessor pattern.
     *
     * @return Attribute<list<string>, array<string, mixed>>
     */
    protected function attendeeEmails(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $attendees = $this->checklistArray()['attendees'] ?? null;

                /** @var list<string> $emails */
                $emails = is_array($attendees)
                    ? array_values(array_filter($attendees, static fn (mixed $email): bool => is_string($email)))
                    : [];

                return $emails;
            },
            set: fn (array $value): array => ['checklist' => json_encode([
                ...$this->checklistArray(),
                'attendees' => array_values($value),
            ])],
        );
    }

    /**
     * The table() repeater's value: ordinary keyed rows, since table mode is presentation only.
     * The same JSON-column ride-along.
     *
     * @return Attribute<list<array<string, mixed>>, array<string, mixed>>
     */
    protected function budgetLines(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $budget = $this->checklistArray()['budget'] ?? null;

                /** @var list<array<string, mixed>> $rows */
                $rows = is_array($budget)
                    ? array_values(array_filter($budget, static fn (mixed $row): bool => is_array($row)))
                    : [];

                return $rows;
            },
            set: fn (array $value): array => ['checklist' => json_encode([
                ...$this->checklistArray(),
                'budget' => array_values($value),
            ])],
        );
    }

    /**
     * The checklist column as a plain array, whatever it currently holds. Read
     * through getAttribute() rather than the property so the cast runs and the
     * shape is genuinely unknown to static analysis, which it is: this is a JSON
     * column an app can write anything into.
     *
     * @return array<string, mixed>
     */
    private function checklistArray(): array
    {
        $checklist = $this->getAttribute('checklist');

        if (! is_array($checklist)) {
            return [];
        }

        /** @var array<string, mixed> $checklist */
        return $checklist;
    }

    /**
     * The date cast carries an explicit Y-m-d so attributesToArray() hands Form::fill() the ISO
     * shape the DatePicker expects, and tags round-trip as the plain array the TagsInput carries.
     *
     * metadata is the one class cast on purpose: `Model::hasCast()` recognises the string 'array'
     * by name but not AsArrayObject, so a dot path over metadata is display-only until the column
     * declares jsonPath(). A plain 'array' cast would exercise nothing.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'tags' => 'array',
            'attachments' => 'array',
            'stack' => 'array',
            'is_featured' => 'boolean',
            'archived_at' => 'datetime',
            'checklist' => 'array',
            // An ordered list of typed blocks, [{"type": "heading", "data": {...}}, ...], v5's
            // stored shape and the Builder's wire value.
            'content' => 'array',
            'metadata' => AsArrayObject::class,
        ];
    }

    /**
     * The relationship select: the form resolves owner options through this relation, and its
     * options route serves the name search.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The second create-option select's target. Two selects on one form that can both create a
     * person make the correlation token observable; with one, any routing rule looks correct.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * TasksRelationManager scopes its table and every mutation through this relation, which makes
     * another project's task unreachable.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * A project's collaborators, each with a pivot `role`. CollaboratorsRelationManager reads it
     * through the `pivot.role` dot path and writes it through the flat `role` field the
     * RelationManager base splits back out.
     *
     * @return BelongsToMany<User, $this>
     */
    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    /**
     * The collaborators' avatars as a plain list, since a stacked ImageColumn's value is a list of
     * sources. The names ride alongside in the same order, because a stacked image's alt() closure
     * receives only its `index`.
     *
     * Attributes rather than plain methods: a column key resolves through data_get(), which
     * reaches getAttribute(), and Eloquent treats a public method returning a non-relationship as
     * a broken relationship and throws.
     *
     * @return Attribute<list<string>, never>
     */
    protected function collaboratorAvatars(): Attribute
    {
        return Attribute::get(fn (): array => array_values(array_map(
            static fn (User $user): string => $user->avatar,
            $this->collaborators->all(),
        )));
    }

    /** @return Attribute<list<string>, never> */
    protected function collaboratorNames(): Attribute
    {
        return Attribute::get(fn (): array => array_values(array_map(
            static fn (User $user): string => $user->name,
            $this->collaborators->all(),
        )));
    }

    /**
     * The pivot tables have no foreign key to cascade, and the tasks go by database cascade, which
     * fires no model events, so the label rows of the project and of its tasks are removed here,
     * before the delete.
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (Project $project): void {
            $project->collaborators()->detach();
            $project->labels()->detach();
            $project->tasks->each(fn (Task $task): int => $task->labels()->detach());
        });
    }

    /**
     * A project's labels, each with a pivot `note`. The same `labelables` table carries Task rows
     * too, so the picker's morph-type exclusion has something real to exclude.
     *
     * @return MorphToMany<Label, $this>
     */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(Label::class, 'labelable')->withPivot('note');
    }
}
