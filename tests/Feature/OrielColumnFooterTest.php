<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Pages\OrielColumnFooterPage;
use Oriel\Oriel\Page;

// The column footer demo over HTTP: the footer rides its column, and a footer action runs on the
// page's call route and writes the session the records read (ADR-0174).

/** @return array<string, mixed> */
function columnFooterProps(): array
{
    $schema = test()->get('/oriel-column-footer', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
    ])->assertOk()->json('props.envelope.schema');

    $table = findFirstNodeOfType($schema, 'table');

    expect($table)->not->toBeNull();

    return $table['props'];
}

it('sends the footer on the two columns that declare one, and no footer slot on the table', function (): void {
    $props = columnFooterProps();

    expect(array_column($props['columns'], 'footer', 'key'))->toHaveKeys(['feature', 'plan_pro'])
        ->and($props['columns'][2])->not->toHaveKey('footer')
        ->and(array_column($props['columns'][1]['footer'], 'key'))->toBe(['enable-all', 'disable-all']);
});

it('writes every row of the Pro column from a footer action, and reads it back', function (): void {
    expect(array_column(columnFooterProps()['rows'], 'plan_pro'))->each->toBe(['value' => false]);

    $this->post('/oriel-column-footer/'.Page::CALL_SEGMENT.'/enable-all')->assertRedirect();

    expect(OrielColumnFooterPage::pro())->each->toBeTrue()
        ->and(array_column(columnFooterProps()['rows'], 'plan_pro'))->each->toBe(['value' => true]);

    $this->post('/oriel-column-footer/'.Page::CALL_SEGMENT.'/disable-all')->assertRedirect();

    expect(OrielColumnFooterPage::pro())->each->toBeFalse();
});
