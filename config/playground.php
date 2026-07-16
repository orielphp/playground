<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reset demo data visibility (ADR-0017 D3 demo)
    |--------------------------------------------------------------------------
    |
    | Drives the actions page's "Reset demo data" button through a closure
    | passed to visible(), proving a page-level closure omits a component's
    | entire node from the wire when it resolves false.
    |
    */

    'enable_reset_demo_data' => env('PLAYGROUND_ENABLE_RESET_DEMO_DATA', true),

    /*
    |--------------------------------------------------------------------------
    | Contact form topics (ADR-0017 D2 demo)
    |--------------------------------------------------------------------------
    |
    | Drives the contact form's topic Select through a closure passed to
    | options(), proving the array is read at serialization rather than at
    | construction.
    |
    */

    'contact_topics' => [
        'sales' => 'Sales',
        'support' => 'Support',
        'feedback' => 'Feedback',
    ],

];
