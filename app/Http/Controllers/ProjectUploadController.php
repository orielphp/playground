<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Uploads\Upload;

/**
 * The application's own upload endpoint. Oriel registers no route; the package supplies the token
 * format, and this file is the whole security contract:
 *
 * 1. Authorization is the route's, declared in routes/web.php with middleware.
 * 2. Validation runs before storage: the field's `validateUpload()` throws a 422 before
 * Upload::receive() is called, so a refused file is never written.
 * 3. The field is whitelisted server side, never trusted from the body, or a token minted for
 * another field would work here.
 * 4. The file lands in the temporary store (config/oriel.php), unreachable from the record until a
 * submit claims it; `oriel:prune-uploads` sweeps unclaimed ones.
 */
class ProjectUploadController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // The field is resolved against the form's own declarations, so the rules are the ones the
        // matching field declares rather than anything looked up with a key the request supplied,
        // and a name the form does not have is refused.
        $field = $request->string('field')->toString();
        $declared = ProjectResource::uploadField($field);

        abort_if($declared === null, 422);

        // Validation runs before Upload::receive(), so a refused file is never written.
        $file = $declared->validateUpload($request);

        return response()->json(Upload::receive($file, $field)->toArray());
    }
}
