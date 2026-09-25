<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A settings record that commits without a page visit. The form's authorizeSaveUsing() closure
 * checks `owner`, so beyond its four columns the model only answers who owns it.
 */
class WorkspaceSetting extends Model
{
    protected $fillable = ['owner_id', 'name', 'notifications_enabled', 'visibility', 'seat_limit'];

    protected function casts(): array
    {
        return [
            'notifications_enabled' => 'boolean',
            'seat_limit' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
