<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Oriel\Oriel\Schema\Configurations\SavedView as OrielSavedView;

/**
 * The ADR-0069 demo's storage: a named table configuration this application owns.
 *
 * The whole integration is `toOriel()` below, and it is deliberately dull. The app
 * stores what the boundary handed it (`validateSavedView()` returns canonical
 * parameters and, when the reader asked for it, a bounded column payload) and
 * hands the same thing back on the next render. It never inspects the parameters,
 * because it never has to: the only side that knows what a table's state means is
 * the table.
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
     * The views one reader may see on one table: their own, plus everything
     * shared. This is the query Oriel never writes, and the reason it does not:
     * who may SEE a view is an ordinary application question about an ordinary
     * application table.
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
