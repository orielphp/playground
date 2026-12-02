<?php

namespace App\Pages;

use App\Models\User;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/**
 * A container bound to a BelongsTo: the first member's name, and beside it the member's team,
 * whose fields are filled from and saved to the team through `team()`. Renaming the team updates
 * it for everyone in it; naming a team for a member with none creates it and points the member at
 * it, v5's inverted write; clearing the name dissociates rather than deleting the team, where v5
 * deletes it.
 */
class OrielTeamMembershipPage extends Page
{
    protected static ?string $title = 'Oriel Team Membership';

    protected static ?string $navigationLabel = 'Team membership';

    protected static ?string $navigationIcon = 'users-round';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $member = self::member();

        return [
            Heading::make('Team membership')->level(1),

            Text::make('The team below is its own record, reached through the member. Renaming it renames it for everyone in it; clearing the name takes this member out of the team and keeps the team.'),

            Section::make($member === null ? 'No members yet' : $member->name)
                ->description($member === null ? 'Seed the database to edit a membership.' : 'The first member of the workspace')
                ->schema($member === null ? [] : [self::membershipForm($member)]),
        ];
    }

    /**
     * The one declaration the page renders and the request validates, so the
     * rules the server applies are the ones the reader was shown.
     */
    public static function membershipForm(User $member): Form
    {
        return Form::make(route('oriel-team-membership.update', absolute: false))
            ->method('put')
            ->submitLabel('Save membership')
            ->schema([
                TextInput::make('name')->label('Member name')->required()->maxLength(120),
                Fieldset::make('Team')
                    ->relationship('team', condition: fn (?array $state): bool => filled($state['name'] ?? null))
                    ->schema([
                        TextInput::make('name')
                            ->label('Team name')
                            ->maxLength(120)
                            ->live(onBlur: true)
                            // Refused by the server alone, so a refusal of a
                            // field inside the relation has something to show.
                            ->rules(['not_in:Everyone,Admins'])
                            ->helperText('Leave it empty to leave the team. "Everyone" and "Admins" are reserved.'),
                        // Read relative to the relation, so `name` here is the team's name, not
                        // the member's.
                        Text::make('Saving now takes this member out of the team. The team itself is kept.')
                            ->visible(fn (Get $get): bool => $member->team_id !== null && blank($get('name'))),
                    ]),
            ])
            ->fill($member->only(['name']))
            ->fillRelationships($member);
    }

    /**
     * The demo's member, the first demo person by id, never an account that can sign in (decision
     * D1). Nullable, so an unseeded database still renders the page.
     */
    public static function member(): ?User
    {
        return User::query()->where('demo', true)->orderBy('id')->first();
    }
}
