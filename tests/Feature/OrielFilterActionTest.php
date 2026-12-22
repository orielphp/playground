<?php

use Oriel\Oriel\Testing\CallsActions;

uses(CallsActions::class);

// The dashboard FilterAction demo: Apply redirects to the page with the filters in the URL, and the stat reads them.
it('applies the header modal\'s filters through the URL', function () {
    $this->callAction('/oriel-filter-action', 'filter', ['status' => 'paid'])->assertRedirect('/oriel-filter-action?filters%5Bstatus%5D=paid');

    // The select's own options hold "paid", so the stat is read by what follows its value.
    expect(json_encode($this->get('/oriel-filter-action?filters[status]=paid')->assertOk()->viewData('page')['props']['envelope']['schema']))->toContain('"value":"paid","description"');
});

it('says Any until a filter is applied', function () {
    expect(json_encode($this->get('/oriel-filter-action')->assertOk()->viewData('page')['props']['envelope']['schema']))->toContain('"value":"Any","description"');
});

it('draws the Filters header action', function () {
    expect(json_encode($this->get('/oriel-filter-action')->assertOk()->viewData('page')['props']['envelope']['schema']))->toContain('"key":"filter"');
});
