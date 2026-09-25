<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The application's own markdown endpoints. Oriel registers no route for them; the package
 * supplies the boundary: `renderPreview()` turns reader markdown into safe HTML, and
 * `validateFileAttachment()` turns a request into a file this app may store.
 *
 * The field is rebuilt from the resource, because the boundary's answers depend on its
 * declarations (accepted types, size ceiling, preview), so the endpoint cannot drift from the form
 * it serves.
 */
class ProjectMarkdownController extends Controller
{
    /**
     * The preview: markdown in, sanitized HTML out. This is generated from whatever a reader
     * typed, a stricter source than CodeEntry's record state; both belts live in the package's
     * `MarkdownRenderer`, so no application can forget one.
     */
    public function preview(Request $request): JsonResponse
    {
        return response()->json([
            'html' => ProjectResource::descriptionEditor()->renderPreview($request),
        ]);
    }

    /**
     * An attachment: a file in, a durable public URL out. No upload token here: a token is
     * field-bound and resolved at submit, while a URL embedded in markdown must outlive the form,
     * the same concession v5 makes by having `fileAttachmentsVisibility()` throw.
     *
     * So an attachment is public the moment it is uploaded, and an abandoned draft leaves the file
     * behind. A real application would sweep unreferenced attachments; this playground does not.
     */
    public function attach(Request $request): JsonResponse
    {
        // The boundary re-checks the field's declared type and size constraints
        // on the server, where the copies on the wire were only an affordance.
        $file = ProjectResource::descriptionEditor()->validateFileAttachment($request);

        $path = $file->store('markdown-attachments', 'public');

        // `store()` answers false when the disk write fails; a URL built from `false` would embed
        // a broken image reference in the reader's document.
        abort_if($path === false, 500, 'The attachment could not be stored.');

        return response()->json([
            'url' => Storage::disk('public')->url($path),
        ]);
    }
}
