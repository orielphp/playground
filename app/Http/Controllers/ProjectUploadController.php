<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Uploads\Upload;

/**
 * The application's own upload endpoint (ADR-0042 U2 option a).
 *
 * Oriel registers no route for this, exactly as it registers none for the async
 * options fetch (ADR-0031 D1) or the cell edit (ADR-0033 D2). What the package
 * supplies is the token format; everything on this page is the application's,
 * and it is the whole security contract in one file:
 *
 * 1. AUTHORIZATION is the route's, declared in routes/web.php with middleware.
 *    Nothing about holding an upload URL grants the right to use it.
 * 2. VALIDATION RUNS BEFORE STORAGE. `$request->validate()` throws a 422 before
 *    Upload::receive() is ever called, so a refused file is never written. This
 *    is the pin the mutation check breaks.
 * 3. The FIELD is whitelisted server side, never trusted from the body, which is
 *    the ADR-0033 D2 doctrine applied one field over: a token minted for a field
 *    this endpoint does not serve would otherwise be a token for any field.
 * 4. The file lands in the Oriel temporary store (config/oriel.php), not in its
 *    final home. Nothing here is reachable from the record until a form submit
 *    claims it, and an unclaimed one is swept by `oriel:prune-uploads`.
 */
class ProjectUploadController extends Controller
{
    /** What each field on the project form will accept, and how much of it. */
    private const FIELDS = [
        'brief_path' => ['mimes:pdf,png,jpg', 'max:2048'],
        'attachments' => ['mimes:pdf,png,jpg,txt', 'max:5120'],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        // The field is resolved against this endpoint's own whitelist first, so
        // the per-field rules below are chosen by the server rather than looked
        // up with a key the request supplied.
        $field = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(self::FIELDS))],
        ])['field'];

        $request->validate([
            'file' => ['required', 'file', ...self::FIELDS[$field]],
        ]);

        $file = $request->file('file');

        // Only reachable when the rules above passed, which is what makes the
        // ordering here the guarantee rather than a convention.
        abort_unless($file !== null && ! is_array($file), 422);

        return response()->json(
            Upload::receive($file, $field)->toArray(),
        );
    }
}
