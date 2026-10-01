<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrielInlineLabelController extends Controller
{
    /** Validated and thrown away: the demo's point is where the error message lands. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email'],
        ]);

        return back();
    }
}
