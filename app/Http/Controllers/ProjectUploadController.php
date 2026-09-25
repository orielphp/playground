<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Uploads\Upload;

/**
 * The application's own upload endpoint. Oriel registers no route; the package supplies the token
 * format, and this file is the whole security contract:
 *
 * 1. Authorization is the route's, declared in routes/web.php with middleware.
 * 2. Validation runs before storage: `$request->validate()` throws a 422 before Upload::receive()
 * is called, so a refused file is never written.
 * 3. The field is whitelisted server side, never trusted from the body, or a token minted for
 * another field would work here.
 * 4. The file lands in the temporary store (config/oriel.php), unreachable from the record until a
 * submit claims it; `oriel:prune-uploads` sweeps unclaimed ones.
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
