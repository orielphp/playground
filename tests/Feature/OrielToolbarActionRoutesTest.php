<?php

declare(strict_types=1);

use App\Resources\ProjectResource;
use App\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Every toolbar action's declared METHOD and URL must resolve to the route the
 * author meant.
 *
 * This guard exists because all three of ADR-0080's bulk twins were dead from
 * the day they shipped and nothing noticed for two days. `RestoreBulkAction`
 * declares `put` and both delete twins declare `delete` (their `instantiate()`
 * bodies), and `routes/web.php` registered all three as POST. The failure was
 * silent in the worst available way: the PUT did not 405, it fell through to
 * the resource's own `PUT /oriel-projects/{record}` route with `{record}` bound
 * to the literal string "bulk-restore", so a reader clicking Restore selected
 * got a ModelNotFoundException out of the EDIT page.
 *
 * Every existing layer was blind to it, and the reasons are worth naming
 * because they are why this file is a FEATURE test rather than another browser
 * one. The Feature tests post to each route directly with the verb the route
 * declares, so they never read the action's. The Browser suite never clicked
 * these three at all. And the action's own serialization is correct in
 * isolation: `method` and `action` are each exactly what the author asked for.
 * The untruth is only visible where the two meet, which is the router.
 *
 * It walks the SERIALIZED envelope rather than a hand-written list, so an
 * action added later is covered without anybody remembering this file.
 */

/**
 * Every `{method, url}` an action in this subtree would send, label included so
 * a failure names the button a reader clicks rather than a node index.
 *
 * @param  array<string, mixed>  $node
 * @return list<array{label: string, method: string, url: string}>
 */
function toolbarActionRequests(array $node): array
{
    /** @var array<string, mixed> $props */
    $props = $node['props'] ?? [];

    $requests = [];
    $action = $props['action'] ?? null;

    if (is_string($action) && $action !== '') {
        $requests[] = [
            'label' => is_string($props['label'] ?? null) ? $props['label'] : (string) ($node['type'] ?? '?'),
            'method' => strtoupper(is_string($props['method'] ?? null) ? $props['method'] : 'post'),
            'url' => $action,
        ];
    }

    /** @var list<array<string, mixed>> $children */
    $children = $node['children'] ?? [];

    /** @var array<string, list<array<string, mixed>>> $slots */
    $slots = $node['slots'] ?? [];

    foreach ([...$children, ...array_merge([], ...array_values($slots))] as $child) {
        if (is_array($child)) {
            $requests = [...$requests, ...toolbarActionRequests($child)];
        }
    }

    return $requests;
}

/**
 * One table's toolbar actions, serialized exactly as a reader receives them.
 *
 * @return list<array{label: string, method: string, url: string}>
 */
function toolbarActionsOf(Table $table): array
{
    $node = $table->toNode();

    /** @var list<array<string, mixed>> $toolbar */
    $toolbar = $node['props']['toolbarActions'] ?? $node['slots']['toolbar'] ?? [];

    return toolbarActionRequests(['children' => $toolbar]);
}

/** The route this request would actually reach, or null when it reaches none. */
function routeReachedBy(string $method, string $url): ?Route
{
    try {
        return app('router')->getRoutes()->match(Request::create($url, $method));
    } catch (Throwable) {
        return null;
    }
}

dataset('toolbars', [
    'projects' => [fn (): Table => ProjectResource::getTable()],
    'users' => [fn (): Table => UserResource::getTable()],
]);

it('resolves every toolbar action to the route the author meant', function (Closure $table) {
    $requests = toolbarActionsOf($table());

    // The positive control. A guard over an empty list passes vacuously, and a
    // silent vacuous pass is the exact failure this whole file answers.
    expect($requests)->not->toBeEmpty();

    foreach ($requests as $request) {
        $route = routeReachedBy($request['method'], $request['url']);
        $where = "{$request['method']} {$request['url']} ({$request['label']})";

        expect($route)->not->toBeNull("{$where} reaches no route at all");

        // Reaching A route is not enough, because the defect this was written
        // for reached one: it reached the resource's parameterised `{record}`
        // route with the action's own operation name bound as a model key. So
        // the LAST segment the author wrote must survive as a literal. A
        // parameter earlier in the path is ordinary and legal — a
        // parent-scoped relation-manager endpoint has one — but an operation
        // name swallowed as a key is always the bug.
        $wrote = basename(parse_url($request['url'], PHP_URL_PATH) ?: '');
        $reached = basename($route->uri());

        expect($reached)->not->toStartWith(
            '{',
            "{$where} reached {$route->uri()}, which binds \"{$wrote}\" as a route parameter rather than matching it literally",
        );
    }
})->with('toolbars');
