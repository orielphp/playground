<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * The date cast carries the explicit Y-m-d format so attributesToArray()
     * hands Form::fill() the ISO shape the DatePicker wire expects, and tags
     * round-trip as the plain array the TagsInput wire carries (ADR-0029 R4).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'tags' => 'array',
            'stack' => 'array',
            'is_featured' => 'boolean',
            'archived_at' => 'datetime',
            'checklist' => 'array',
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
}
