<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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
 * @property bool $demo
 * @property int|null $team_id
 * @property-read string $avatar
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The demo's one privileged record. The users table refuses to select it and the prefill
     * channel refuses to serve it; the address lives here so the two cannot drift.
     */
    public const string WORKSPACE_OWNER_EMAIL = 'owner@example.com';

    public function isWorkspaceOwner(): bool
    {
        return $this->email === self::WORKSPACE_OWNER_EMAIL;
    }

    /**
     * Whether an open demo may read or write this row: a demo person (`demo`), which never signs
     * in, or the reader's own account. Any other account answers 403 (decision D1).
     */
    public function isOpenTo(?self $reader): bool
    {
        return $this->demo || $this->is($reader);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'subscribed' => 'boolean',
            'demo' => 'boolean',
        ];
    }

    /**
     * A deterministic initials avatar as an inline SVG data URI, so the ImageColumn demo needs no
     * network fetch and the browser suite stays offline. Derived from the name: the initials and a
     * hue hashed from it.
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
     * The relationship-filter target: the users table filters by team through
     * SelectFilter::relationship('team', 'name').
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * OwnedProjectsRelationManager's relation: the projects this user owns, trashed ones included
     * once the manager's record resolution drops the soft delete scope.
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }
}
