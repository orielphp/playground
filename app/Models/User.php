<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property bool $subscribed
 * @property int|null $team_id
 * @property-read string $avatar
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The demo's one privileged record. The users table refuses to select it
     * (ADR-0040 S2) and the prefill channel refuses to serve it, and both used to
     * spell the address out; the rule lives here so the two cannot drift.
     */
    public const string WORKSPACE_OWNER_EMAIL = 'owner@example.com';

    public function isWorkspaceOwner(): bool
    {
        return $this->email === self::WORKSPACE_OWNER_EMAIL;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'subscribed' => 'boolean',
        ];
    }

    /**
     * A deterministic, hermetic initials avatar as an inline SVG data URI, so
     * the ADR-0024 ImageColumn demo renders without any network fetch (the
     * browser suite stays offline and stable). Derived purely from the name:
     * the initials and a hue hashed from the name.
     *
     * @return Attribute<string, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): string => $this->avatarDataUri());
    }

    private function avatarDataUri(): string
    {
        /** @var Collection<int, string> $parts */
        $parts = Collection::make(explode(' ', trim($this->name)))
            ->filter()
            ->map(fn (string $part): string => mb_substr($part, 0, 1));

        $initials = mb_strtoupper($parts->take(2)->implode(''));
        $hue = (int) (crc32($this->name) % 360);

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72" viewBox="0 0 72 72">'
            .'<rect width="72" height="72" fill="hsl(%d 55%% 45%%)"/>'
            .'<text x="36" y="36" dy="0.35em" font-family="sans-serif" font-size="30" fill="#ffffff" text-anchor="middle">%s</text>'
            .'</svg>',
            $hue,
            htmlspecialchars($initials, ENT_QUOTES),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * The ADR-0030 relationship-filter demo target: the users table filters by
     * team through SelectFilter::relationship('team', 'name').
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
