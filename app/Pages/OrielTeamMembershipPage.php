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
 * ADR-0104's demo: a container bound to a BelongsTo. The first member's own
 * name, and beside it the team the member belongs to, whose fields are the
 * TEAM's, filled from it and saved to it through the member's `team()` relation.
 *
 * The three things a BelongsTo can do are all reachable here. Renaming the team
 * updates it, for everyone in it, because the team is shared. Naming a team when
 * the member has none creates it and then the member points at it, v5's
 * inverted write. And clearing the name leaves the team without deleting it,
 * which is the maintainer's verdict on v5's delete ("Dissociate BelongsTo").
 */
class OrielTeamMembershipPage extends Page
{
    protected static ?string $title = 'Oriel Team Membership';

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
                        // Read relative to the relation, so `name` here is the
                        // team's name, not the member's (ADR-0048's relative $get).
                        Text::make('Saving now takes this member out of the team. The team itself is kept.')
                            ->visible(fn (Get $get): bool => $member->team_id !== null && blank($get('name'))),
                    ]),
            ])
            ->fill($member->only(['name']))
            ->fillRelationships($member);
    }

    /**
     * The demo's member, the first by id. Nullable, for the reason
     * OrielReactivePage::assignedTask() records: an unseeded database should
     * still render the page.
     */
    public static function member(): ?User
    {
        return User::query()->orderBy('id')->first();
    }
}
