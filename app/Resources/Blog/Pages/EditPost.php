<?php

namespace App\Resources\Blog\Pages;

use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's EditPost: titled by the post, View and Delete in the header. */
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

    private function post(): Post
    {
        /** @var Post $post */
        $post = $this->getRecord();

        return $post;
    }
}
