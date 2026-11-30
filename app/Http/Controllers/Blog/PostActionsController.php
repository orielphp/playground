<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Resources\Blog\PostResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Uploads\Upload;

/** The posts' own routes: the image upload, the Blog editors' attachments and the bulk delete. The publish toggle, Quick publish and Unpublish are closures on the resource. */
class PostActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = PostResource::imageField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'image')->toArray());
    }

    /** Attach files for every Blog rich editor. */
    public function attach(Request $request): JsonResponse
    {
        $editor = PostResource::richEditor('content');

        return response()->json($editor->saveUploadedFileAttachment($editor->validateFileAttachment($request)));
    }
}
