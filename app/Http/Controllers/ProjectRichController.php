<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The application's own rich-editor attachment endpoint (ADR-0057 D4).
 *
 * ONE endpoint here where the markdown sibling has two, and the missing one is
 * the interesting half: a rich editor needs no preview, because the editing
 * surface already shows the finished document. ADR-0056 D2 built a server-rendered
 * preview precisely because markdown does not look like its output; this field's
 * problem is the opposite one, and it is solved at the READ side instead, by
 * `->html()` on the entry.
 *
 * The URL contract is ADR-0056 D3's, inherited unchanged rather than reshaped: the
 * application owns the route, and it answers with a durable public URL rather than
 * an ADR-0042 token, because a URL embedded in a stored document has to outlive
 * the form and resolve wherever that document is later displayed.
 *
 * The same consequence the markdown controller states applies here and is not
 * restated as if it were new: an attachment is public the moment it is uploaded,
 * before the form is saved, and an abandoned draft leaves the file behind.
 *
 * WHY THE FIELD IS REBUILT FROM THE RESOURCE rather than constructed inline: the
 * boundary's answers depend on the field's own declarations, so reading them off
 * the resource means the endpoint cannot drift from the form it serves.
 */
class ProjectRichController extends Controller
{
    public function attach(Request $request): JsonResponse
    {
        // The boundary re-checks the field's declared type and size constraints
        // on the server, where the copies on the wire were only an affordance.
        $file = ProjectResource::bodyEditor()->validateFileAttachment($request);

        $path = $file->store('rich-attachments', 'public');

        // `store()` answers false when the disk write fails, and answering with a
        // URL built from `false` would hand the editor a broken image reference it
        // would then embed in the reader's document permanently.
        abort_if($path === false, 500, 'The attachment could not be stored.');

        return response()->json([
            'url' => Storage::disk('public')->url($path),
        ]);
    }
}
