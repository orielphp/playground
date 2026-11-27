<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\CategoryRequest;
use App\Models\Blog\PostCategory;
use App\Resources\Blog\CategoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/** The blog categories list's modal writes: create, edit, the visibility toggle, Delete and the bulk delete, with the read that prefills the edit modal. */
class CategoryActionsController extends Controller
{
    public function store(CategoryRequest $request): RedirectResponse
    {
        CategoryResource::authorizeMutation('create');

        PostCategory::query()->create($request->validated());

        Notification::make()->title('Created')->success()->send();

        return back();
    }

    /** What the edit modal opens with, read under the write's ability. */
    public function show(PostCategory $category): JsonResponse
    {
        CategoryResource::authorizeMutation('update', $category);

        return response()->json($category->only(['name', 'slug', 'description', 'is_visible']));
    }

    public function update(CategoryRequest $request, PostCategory $category): RedirectResponse
    {
        CategoryResource::authorizeMutation('update', $category);

        $category->update($request->validated());

        Notification::make()->title('Saved')->success()->send();

        return back();
    }

    /** The demo's toggle_visibility: runs at once, the label following the state. */
    public function toggleVisibility(PostCategory $category): RedirectResponse
    {
        CategoryResource::authorizeMutation('update', $category);

        $category->update(['is_visible' => ! $category->is_visible]);

        Notification::make()->title($category->is_visible ? 'Category shown' : 'Category hidden')->success()->send();

        return back();
    }

    public function destroy(PostCategory $category): RedirectResponse
    {
        CategoryResource::authorizeMutation('delete', $category);

        $category->delete();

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

        CategoryResource::authorizeMutation('deleteAny');

        $count = PostCategory::query()->whereKey(CategoryResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 post category deleted|:count post categories deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }
}
