<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** The label of a date filter's chip. The query string is the reader's, so a value that is not a date draws no chip. */
final class DateChip
{
    public static function label(string $prefix, mixed $date): ?string
    {
        return is_string($date) && CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d') ? $prefix.CarbonImmutable::parse($date)->toFormattedDateString() : null;
    }
}
