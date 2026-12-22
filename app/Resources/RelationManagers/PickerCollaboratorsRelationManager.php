<?php

namespace App\Resources\RelationManagers;

use App\Tables\UsersPickerTable;

/** The collaborators manager with the attach picker drawn as a table, v5's `tableSelect()`. It shares the parent's routes. */
class PickerCollaboratorsRelationManager extends CollaboratorsRelationManager
{
    protected static ?string $recordSelectTable = UsersPickerTable::class;
}
