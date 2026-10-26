<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Pages\OrielTableRegionsPage;
use Oriel\Oriel\Page;

// The table regions demo over HTTP: the regions, the placed filter and the column state the
// session keeps, read back on the next visit.

/** @return array<string, mixed> */
function tableRegionsNode(): array
{
    $schema = test()->get('/oriel-table-regions', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
    ])->assertOk()->json('props.envelope.schema');

    $table = findFirstNodeOfType($schema, 'table');

    expect($table)->not->toBeNull();

    return $table;
}

it('serves the five regions, the placed filter and the shortcut views', function (): void {
    User::factory()->create(['name' => 'Ada Lovelace', 'role' => 'admin']);

    $table = tableRegionsNode();

    expect(array_keys($table['slots']))->toEqualCanonicalizing(['toolbar-start', 'toolbar-end', 'above-content', 'below-content', 'footer'])
        ->and(array_column($table['props']['filters'], 'placement', 'name'))->toBe(['role' => 'toolbar-start'])
        ->and(array_column(array_filter($table['props']['savedViews']['items'], fn (array $view): bool => ($view['shortcut'] ?? false) === true), 'key'))->toBe(['admins', 'members']);
});

it('keeps the posted column state in the session and draws the table with it on the next visit', function (): void {
    expect(tableRegionsNode()['props']['columnManager']['persist'])->toBe(['url' => '/oriel-table-regions/'.Page::COLUMNS_SEGMENT.'/crew']);

    $this->postJson('/oriel-table-regions/'.Page::COLUMNS_SEGMENT.'/crew', ['columns' => ['order' => ['email', 'name', 'role', 'created_at'], 'hidden' => ['email']]])
        ->assertNoContent();

    expect(session(OrielTableRegionsPage::COLUMNS_SESSION_KEY))->toBe(['order' => ['email', 'name', 'role', 'created_at'], 'hidden' => ['email']])
        ->and(tableRegionsNode()['props']['columnManager']['persist']['state'])->toBe(['order' => ['email', 'name', 'role', 'created_at'], 'hidden' => ['email']]);
});
