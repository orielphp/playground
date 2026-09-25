<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The rich editor's attachment endpoint. One endpoint where the markdown sibling has two: a rich
 * editor needs no preview, since its surface already shows the finished document. It answers a
 * durable public URL rather than an upload token, because a URL in a stored document must outlive
 * the form; so an attachment is public on upload, and an abandoned draft leaves the file behind.
 *
 * The field is rebuilt from the resource, so the endpoint cannot drift from the form it serves.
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
