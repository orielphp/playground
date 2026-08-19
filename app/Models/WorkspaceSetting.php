<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The ADR-0068 demo target: a settings record that commits without a page visit.
 *
 * `owner` is what the form's authorizeSaveUsing() closure checks, so the model's
 * only job beyond holding the four columns is answering who owns it.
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
