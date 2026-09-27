<?php

namespace App\Http\Controllers;

use App\Resources\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The rich editor's attachment endpoint. One endpoint where the markdown sibling has two: a rich
 * editor needs no preview, since its surface already shows the finished document.
 *
 * The attachment is private: the field stores it on the local disk and answers a temporary URL for
 * the editor to show now plus an encrypted id the stored image keeps, which every later fill and
 * render re-signs. An abandoned draft still leaves the file behind.
 *
 * The field is rebuilt from the resource, so the endpoint cannot drift from the form it serves.
 */
class ProjectRichController extends Controller
{
    public function attach(Request $request): JsonResponse
    {
        $editor = ProjectResource::bodyEditor();

        // The boundary re-checks the field's declared type and size constraints
        // on the server, where the copies on the wire were only an affordance.
        return response()->json($editor->saveUploadedFileAttachment($editor->validateFileAttachment($request)));
    }
}
