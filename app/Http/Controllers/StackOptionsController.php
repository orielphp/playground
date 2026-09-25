<?php

namespace App\Http\Controllers;

use App\Support\StackOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The generic async options endpoint: an ordinary app route the application owns and authorizes,
 * answering ?search= with the pairs encoding. Read-only: it offers options, and
 * StoreProjectRequest's in: rule decides what is accepted.
 */
class StackOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json(StackOptions::search(is_string($search) ? trim($search) : ''));
    }
}
