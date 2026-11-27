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

/** The posts' own routes: the image upload, the Blog editors' attachments, the table's publish toggle, the view page's Quick publish and Unpublish, and the bulk delete. */
class PostActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = PostResource::imageField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'image')->toArray());
    }

    /** The demo's toggle_publish row action: a published post goes back to draft, a draft is published today. */
    public function togglePublish(Post $post): RedirectResponse
    {
        PostResource::authorizeMutation('update', $post);

        $post->update(['published_at' => $post->isPublished() ? null : now()]);

        Notification::make()->title($post->published_at === null ? 'Post unpublished' : 'Post published')->success()->send();

        return back();
    }

    /** A forged request for a post already published is refused, as the page draws no Quick publish there. */
    public function publish(Post $post): RedirectResponse
    {
        PostResource::authorizeMutation('update', $post);
        abort_if($post->isPublished(), 409);

        $post->update(['published_at' => now()]);

        Notification::make()->title('Post published')->success()->send();

        return back();
    }

    public function unpublish(Post $post): RedirectResponse
    {
        PostResource::authorizeMutation('update', $post);
        abort_unless($post->isPublished(), 409);

        $post->update(['published_at' => null]);

        Notification::make()->title('Post unpublished')->warning()->send();

        return back();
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
