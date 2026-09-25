<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Oriel\Oriel\Schema\Configurations\SavedView as OrielSavedView;

/**
 * A named table configuration this application owns. The integration is `toOriel()` below: the app
 * stores what `validateSavedView()` handed it (canonical parameters and, when asked, a bounded
 * column payload) and hands it back on the next render, never inspecting the parameters, since
 * only the table knows what its state means.
 *
 * @property int $id
 * @property string $table_key
 * @property int|null $user_id
 * @property string $label
 * @property array<string, mixed> $parameters
 * @property array<string, mixed>|null $columns
 * @property bool $is_default
 * @property bool $shared
 */
class SavedView extends Model
{
    protected $fillable = ['table_key', 'user_id', 'label', 'parameters', 'columns', 'is_default', 'shared'];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'columns' => 'array',
            'is_default' => 'boolean',
            'shared' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The views one reader may see on one table: their own, plus everything shared. Oriel never
     * writes this query: who may see a view is an ordinary application question.
     *
     * @param  Builder<SavedView>  $query
     * @return Builder<SavedView>
     */
    public function scopeVisibleTo(Builder $query, string $tableKey, ?User $viewer): Builder
    {
        return $query
            ->where('table_key', $tableKey)
            ->where(fn (Builder $scoped) => $scoped
                ->where('shared', true)
                ->when($viewer !== null, fn (Builder $owned) => $owned->orWhere('user_id', $viewer?->getKey())))
            ->orderBy('label');
    }

    /**
     * The one line of integration. `key()` is the row id as a string, because the
     * key travels in the URL that applies the view and in the delete endpoint's
     * `{key}` placeholder.
     */
    public function toOriel(): OrielSavedView
    {
        $view = OrielSavedView::make((string) $this->getKey(), $this->label)
            ->parameters($this->parameters)
            ->shared($this->shared)
            ->default($this->is_default);

        // Declared only when the view actually carries column state, because
        // calling columns() at all is the instruction to apply a layout, and
        // calling it with two empty lists means "reset to the declared one".
        if (is_array($this->columns)) {
            /** @var array<int, string> $order */
            $order = $this->columns['order'] ?? [];
            /** @var array<int, string> $hidden */
            $hidden = $this->columns['hidden'] ?? [];

            $view->columns($order, $hidden);
        }

        return $view;
    }
}
