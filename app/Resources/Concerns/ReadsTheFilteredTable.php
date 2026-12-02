<?php

namespace App\Resources\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Oriel\Oriel\Resources\Resource;

/** A list page's stats count over the table's own search, filters and tab, as v5's page table bridge lets them. */
trait ReadsTheFilteredTable
{
    /**
     * The table's filtered query, read when the first stat is drawn so the first paint builds the
     * table once, and cloned for each stat.
     *
     * @param  class-string<resource>  $resource
     * @return Closure(): Builder<covariant Model>
     */
    protected function filteredTableQuery(string $resource): Closure
    {
        $query = null;

        return function () use (&$query, $resource): Builder {
            $query ??= $resource::getTable()->filteredQuery($this->request()) ?? throw new LogicException($resource.' has no query to count over.');

            return clone $query;
        };
    }
}
