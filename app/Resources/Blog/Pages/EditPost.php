<?php

namespace App\Resources\Blog\Pages;

use App\Models\Blog\Post;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ViewAction;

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
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    private function post(): Post
    {
        /** @var Post $post */
        $post = $this->getRecord();

        return $post;
    }
}
