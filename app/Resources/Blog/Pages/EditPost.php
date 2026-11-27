<?php

namespace App\Resources\Blog\Pages;

use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use App\Resources\Blog\RelationManagers\PostCommentsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;

/** The demo's EditPost: titled by the post, View and Delete in the header, and the comments manager below the form (see ViewPost). */
class EditPost extends EditRecord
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
        $record = ['record' => $this->post()];

        return [
            Action::make('View')->key('view')->color('gray')->url(PostResource::getUrl('view', $record)),
            PostResource::deleteAction()->action(PostResource::routeUrl('destroy', $record)),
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
