<?php

namespace App\Http\Controllers;

use App\Http\Requests\InlineLabelRequest;
use Illuminate\Http\RedirectResponse;

class OrielInlineLabelController extends Controller
{
    /** Validated and thrown away: the demo's point is where the error message lands. */
    public function store(InlineLabelRequest $request): RedirectResponse
    {
        return back();
    }
}
