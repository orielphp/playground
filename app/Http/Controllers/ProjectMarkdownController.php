<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The application's own markdown endpoints (ADR-0056 D2 and D3).
 *
 * Oriel registers no route for either of these, exactly as it registers none for
 * the cell edit (ADR-0033), the reorder (ADR-0055) or the upload (ADR-0042). What
 * the package supplies is the BOUNDARY: `renderPreview()` turns reader-supplied
 * markdown into HTML that is safe to render, and `validateFileAttachment()` turns
 * a request into a file this application may store. Everything else on this page
 * is the application's.
 *
 * WHY THE FIELD IS REBUILT FROM THE RESOURCE rather than constructed inline. The
 * boundary's answers depend on the field's own declarations: which accepted types
 * and which size ceiling, and whether it has a preview at all. Reading them off
 * the resource means the endpoint cannot drift from the form it serves, which is
 * the same reason ADR-0033's cell endpoint resolves its column whitelist from the
 * table rather than from the request body.
 */
class ProjectMarkdownController extends Controller
{
    /**
     * The preview: markdown in, sanitized HTML out.
     *
     * The HTML this returns is the one piece of generated markup the renderer
     * injects, and it is the ADR-0053 CodeEntry bend applied to a STRICTER source.
     * CodeEntry's markup is generated from the record's own state, which an author
     * put there; this is generated from whatever a reader typed into a form. The
     * two belts that make that safe live in the package (`MarkdownRenderer`), not
     * here, so no application can forget one of them.
     */
    public function preview(Request $request): JsonResponse
    {
        return response()->json([
            'html' => ProjectResource::descriptionEditor()->renderPreview($request),
        ]);
    }

    /**
     * An attachment: a file in, a durable public URL out.
     *
     * ADR-0042's signed token deliberately does not apply here. A token is
     * field-bound and resolved when the form submits, whereas a URL embedded in
     * markdown has to survive in the text long after the form is gone and render
     * anywhere that text is displayed. So this endpoint stores immediately and
     * answers with a URL, which is the same concession Filament v5 makes by
     * having `fileAttachmentsVisibility()` throw.
     *
     * The consequence is worth stating plainly rather than leaving implicit: an
     * attachment is public the moment it is uploaded, before the form is saved,
     * and an abandoned draft leaves the file behind. A real application would
     * sweep unreferenced attachments; this playground does not, because the
     * sweeping is the application's policy rather than the pattern being shown.
     */
    public function attach(Request $request): JsonResponse
    {
        // The boundary re-checks the field's declared type and size constraints
        // on the server, where the copies on the wire were only an affordance.
        $file = ProjectResource::descriptionEditor()->validateFileAttachment($request);

        $path = $file->store('markdown-attachments', 'public');

        // `store()` answers false when the disk write fails, and that is a real
        // failure mode rather than a type-checker artefact: answering with a URL
        // built from `false` would hand the editor a broken image reference it
        // would then embed in the reader's document permanently.
        abort_if($path === false, 500, 'The attachment could not be stored.');

        return response()->json([
            'url' => Storage::disk('public')->url($path),
        ]);
    }
}
