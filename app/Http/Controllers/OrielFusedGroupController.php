<?php

namespace App\Http\Controllers;

use App\Http\Requests\FusedGroupRequest;
use Illuminate\Http\RedirectResponse;

class OrielFusedGroupController extends Controller
{
    /** Validated and thrown away: the demo's point is where each member's error lands. */
    public function store(FusedGroupRequest $request): RedirectResponse
    {
        return back();
    }
}
