<?php

namespace App\Resources\Blog\Pages;

use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use App\Resources\Blog\RelationManagers\PostCommentsRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;

/**
 * The demo's ViewPost: titled by the post, Quick publish or Unpublish, then Edit.
 *
 * shortcut: the demo's post has a Comments page of its own (ManageRelatedRecords) and a record sub navigation linking View, Edit and Comments, Oriel has neither, so the comments manager draws below the content here and on the edit page, and View and Edit reach each other through header actions; a related records page and record sub navigation unlock it.
 */
class ViewPost extends ViewRecord
{
    public function getTitle(): string
    {
        return $this->post()->title;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            PostResource::quickPublishAction($this->post()),
            PostResource::unpublishAction($this->post()),
            ...parent::getHeaderActions(),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [...parent::content(), Region::make(PostCommentsRelationManager::getQueryStringIdentifier())];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [PostCommentsRelationManager::getQueryStringIdentifier() => fn (): array => [PostCommentsRelationManager::getDeclaredTable($this->post())]];
    }

    private function post(): Post
    {
        /** @var Post $post */
        $post = $this->getRecord();

        return $post;
    }
}
