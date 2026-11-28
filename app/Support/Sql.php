<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

/** SQL the query builder has no portable form for, in the dialect of the query's connection. */
final class Sql
{
    /**
     * The column's year and month as `YYYY-MM`. MariaDB's grammar extends MySQL's.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function yearMonth(Builder $query, string $column): string
    {
        return match (true) {
            $query->getGrammar() instanceof MySqlGrammar => "date_format({$column}, '%Y-%m')",
            $query->getGrammar() instanceof PostgresGrammar => "to_char({$column}, 'YYYY-MM')",
            $query->getGrammar() instanceof SqlServerGrammar => "format({$column}, 'yyyy-MM')",
            default => "strftime('%Y-%m', {$column})",
        };
    }
}
