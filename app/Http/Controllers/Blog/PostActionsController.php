<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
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

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        PostResource::authorizeMutation('deleteAny');

        $count = Post::query()->whereKey(PostResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 post deleted|:count posts deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
