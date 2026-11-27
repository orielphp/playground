<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\AuthorRequest;
use App\Models\Blog\Author;
use App\Resources\Blog\AuthorResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The blog authors list's modal writes: create, edit, Delete and the bulk delete, with the read that prefills the edit modal. */
class AuthorActionsController extends Controller
{
    public function store(AuthorRequest $request): RedirectResponse
    {
        AuthorResource::authorizeMutation('create');

        Author::query()->create($request->validated());

        Notification::make()->title('Created')->success()->send();

        return back();
    }

    /** What the edit modal opens with, read under the write's ability. */
    public function show(Author $author): JsonResponse
    {
        AuthorResource::authorizeMutation('update', $author);

        return response()->json($author->only(['name', 'email', 'bio', 'github_handle', 'twitter_handle']));
    }

    public function update(AuthorRequest $request, Author $author): RedirectResponse
    {
        AuthorResource::authorizeMutation('update', $author);

        $author->update($request->validated());

        Notification::make()->title('Saved')->success()->send();

        return back();
    }

    public function destroy(Author $author): RedirectResponse
    {
        AuthorResource::authorizeMutation('delete', $author);

        $author->delete();

        Notification::make()->title('Deleted')->success()->send();

        return back();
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

        AuthorResource::authorizeMutation('deleteAny');

        $count = Author::query()->whereKey(AuthorResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 author deleted|:count authors deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
