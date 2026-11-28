<?php

namespace App\Resources\Blog\Pages;

use App\Resources\Blog\RelationManagers\PostCommentsRelationManager;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;

/** The demo's ManagePostComments: the post's comments on a page of their own, at `/blog/posts/{record}/comments`. */
class ManagePostComments extends ManageRelatedRecords
{
    protected static string $relationManager = PostCommentsRelationManager::class;

    protected static ?string $navigationIcon = 'message-square-text';
}
