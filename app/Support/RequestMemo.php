<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use WeakMap;

/**
 * A value computed at most once per request, for the figures several places on one response read
 * (a navigation badge and the shared prop beside it). Keyed on the request object, as core keys its
 * own per request builds, so the next request computes afresh. A null result is not kept.
 */
final class RequestMemo
{
    /** @var WeakMap<Request, array<string, mixed>>|null */
    private static ?WeakMap $values = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public static function remember(string $key, Closure $compute): mixed
    {
        $memo = self::$values ??= new WeakMap;
        $request = request();
        $values = $memo[$request] ?? [];

        if (! isset($values[$key])) {
            $values[$key] = $compute();
            $memo[$request] = $values;
        }

        return $values[$key];
    }
}
