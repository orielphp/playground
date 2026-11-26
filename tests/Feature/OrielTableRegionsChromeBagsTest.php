<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;

// The table regions demo puts one attribute bag on each of the table's three chrome elements. The
// renderer suite (table-chrome-bags.test.ts) draws each bag on its own element; this pins the bags
// the page sends.

it('sends a bag for the table, its toolbar and its pagination, each naming its own element', function (): void {
    User::factory()->create(['name' => 'Ada Admin', 'role' => 'admin']);

    $schema = test()->get('/oriel-table-regions', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
    ])->assertOk()->json('props.envelope.schema');

    $props = findFirstNodeOfType($schema, 'table')['props'] ?? [];

    expect($props['extraAttributes']['data-testid'] ?? null)->toBe('crew-table')
        ->and($props['extraToolbarAttributes']['data-testid'] ?? null)->toBe('crew-toolbar')
        ->and($props['extraPaginationAttributes']['data-testid'] ?? null)->toBe('crew-pagination');
});
