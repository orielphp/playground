<?php

namespace App\Resources\Blog\Pages;

use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's ViewPost: titled by the post, Quick publish or Unpublish, then Edit. */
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

    private function post(): Post
    {
        /** @var Post $post */
        $post = $this->getRecord();

        return $post;
    }
}
