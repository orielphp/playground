<?php

use Inertia\Testing\AssertableInertia;

it('passes a known toaster placement through to the page', function () {
    $this->get(route('oriel-actions', ['alignment' => 'start', 'verticalAlignment' => 'end']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('toasterPlacement', ['alignment' => 'start', 'verticalAlignment' => 'end'])
            ->etc());
});

it('drops a placement a reader invents, leaving the host default', function () {
    $this->get(route('oriel-actions', ['alignment' => 'nowhere', 'verticalAlignment' => 'sideways']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('toasterPlacement')
            ->etc());
});
