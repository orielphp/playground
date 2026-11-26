<?php

declare(strict_types=1);

use App\Models\Shop\Product;

// The products bulk action end to end: a selection, the bulk menu, its form modal, the write and
// the selection the action clears after itself.

it('hides two selected products from the bulk menu, writes them and clears the selection', function () {
    Product::factory()->count(3)->sequence(['name' => 'Alpha'], ['name' => 'Beta'], ['name' => 'Gamma'])->create(['is_visible' => true, 'qty' => 50, 'security_stock' => 1]);

    $page = withoutMotion(visit('/shop/products'))
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="table-body"] tr:nth-child(1) [data-slot="table-select-row"]')
        ->click('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-select-row"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Toggle visibility');

    awaitDialogOpen($page)
        ->click('[data-slot="dialog-content"] [data-slot="toggle-buttons"] >> text=Hidden')
        ->assertNoAccessibilityIssues()
        ->click('[data-slot="dialog-content"] button[type=submit]');

    awaitDialogClosed($page)->assertMissing('[data-slot="table-selection-count"]');

    expect(Product::query()->orderBy('name')->pluck('is_visible', 'name')->all())->toBe(['Alpha' => false, 'Beta' => false, 'Gamma' => true]);

    $page->assertNoJavaScriptErrors();
});
