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
        if (! isset($memo[$request][$key])) {
            $value = $compute();
            // Read the request's values after computing: a computation may remember values of its own.
            $memo[$request] = [...$memo[$request] ?? [], $key => $value];
        }

        return $memo[$request][$key];
    }
}
