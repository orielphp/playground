<?php

namespace App\Http\Controllers;

use App\Support\StackOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The generic async options endpoint demo (ADR-0031 D1, the optionsUrl
 * surface): an ordinary app route the application owns and authorizes,
 * answering ?search= with the ADR-0006 pairs encoding. Read-only per
 * ADR-0018 D3 — it offers options; StoreProjectRequest's in: rule is what
 * accepts or rejects a submitted value.
 */
class StackOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json(StackOptions::search(is_string($search) ? trim($search) : ''));
    }
}
