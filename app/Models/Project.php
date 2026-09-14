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

    // ADR-0080's demo. Projects is the richest table here, so the trashed
    // filter, the three row presets and the bulk twins all land on the surface
    // that already has the most to show them against.
    use SoftDeletes;

    protected $guarded = [];

    /**
     * ADR-0043's demo needs the checklist's rows to be a form field, and a form
     * field's name is a flat state key: `checklist.items` would submit as a
     * literal dotted key rather than as a path into the JSON column. Appending an
     * accessor gives Form::fill() a top-level `checklist_items` to read and the
     * mutator a place to write it back, so ONE column is read by the infolist's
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
     * ADR-0064 D1. The simple() repeater's demo value: a FLAT list of scalars,
     * because that IS the mode's stored shape. Rides another key of the same
     * checklist JSON column through the same accessor pattern as
     * checklist_items, so the demo needs no new column.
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
     * ADR-0064 D2. The table() repeater's demo value: ordinary keyed rows,
     * because table mode is presentation only and the stored shape does not
     * move. Same JSON-column ride-along as the two above.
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
     * The date cast carries the explicit Y-m-d format so attributesToArray()
     * hands Form::fill() the ISO shape the DatePicker wire expects, and tags
     * round-trip as the plain array the TagsInput wire carries (ADR-0029 R4).
     *
     * metadata is the one CLASS cast among these on purpose: every other JSON
     * column here is the string 'array', which Model::hasCast() recognises by
     * name, so none of them exercises Column::jsonPath() (core commit
     * 275fbf7). AsArrayObject compares by class string instead, which
     * hasCast() cannot see, so a dot path over metadata is display-only until
     * the column itself declares jsonPath(). A plain 'array' cast would have
     * demonstrated nothing.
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
            // ADR-0043 B1. An ordered list of TYPED blocks,
            // [{"type": "heading", "data": {...}}, ...], which is v5's stored
            // shape and the Builder's wire value unchanged.
            'content' => 'array',
            'metadata' => AsArrayObject::class,
        ];
    }

    /**
     * The ADR-0031 relationship select demo: the resource form resolves the
     * owner options through this relation, and its options route serves the
     * name search.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The second create-option select's target (ADR-0046 Part 0b). Two selects on
     * one form that can BOTH create a person is what makes the correlation token
     * observable: with one, any routing rule looks correct.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * The ADR-0037 relation-manager demo. TasksRelationManager scopes its whole
     * table and every mutation through this relation, which is what makes a
     * task from another project unreachable.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * The ADR-0047 BelongsToMany demo: a project's collaborators, each carrying
     * a `role` on the pivot row. CollaboratorsRelationManager reads and writes
     * that pivot through the `pivot.role` dot path and the flat `role` form
     * field the RelationManager base splits back out.
     *
     * @return BelongsToMany<User, $this>
     */
    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    /**
     * The ADR-0049 stacked-image demo: the collaborators' avatars as a plain
     * list, since an ImageColumn's stacked value is a list of sources. The names
     * ride alongside in the same order, because a stacked image's alt() closure
     * receives its `index` and nothing else could name the third avatar in a row.
     *
     * Both are ATTRIBUTES rather than plain methods, and that is not cosmetic: a
     * column key resolves through data_get(), which on a Model reaches
     * getAttribute(), and Eloquent treats a public method returning a non
     * relationship as a broken relationship and throws. The same reason
     * `checklist_items` is an attribute.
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
     * The ADR-0047 MorphToMany demo: a project's labels, each carrying a `note`
     * on the pivot row. The same `labelables` table also carries Task rows, so
     * the picker's morph-type exclusion (ProjectLabelsRelationManager) has
     * something real to not exclude.
     *
     * @return MorphToMany<Label, $this>
     */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(Label::class, 'labelable')->withPivot('note');
    }
}
