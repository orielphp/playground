<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Resources\HR\ProjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Projects group's own route: Attach files for the task and project descriptions. */
class ProjectActionsController extends Controller
{
    public function attach(Request $request): JsonResponse
    {
        $editor = ProjectResource::richEditor('description');

        return response()->json($editor->saveUploadedFileAttachment($editor->validateFileAttachment($request)));
    }
}
