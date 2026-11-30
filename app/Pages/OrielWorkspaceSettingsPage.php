<?php

namespace App\Pages;

use App\Models\User;
use App\Models\WorkspaceSetting;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The non-navigating save demo: two triggers on one endpoint. The toggle commits the moment it
 * flips, and the access section's button commits without navigating; both send the body a submit
 * sends, so one FormRequest validates all three paths. The ordinary submit stays, to show the two
 * coexist without competing for the form's state.
 *
 * The reader is chosen with `?as=owner@example.com` (ActingAsDemoUser), since these pages are
 * public and the boundary needs someone to authorize. The second seeded workspace has a different
 * owner, the refusal's positive control.
 */
class OrielWorkspaceSettingsPage extends Page
{
    protected static ?string $title = 'Oriel Workspace Settings';

    protected static ?string $navigationLabel = 'Workspace';

    protected static ?string $navigationIcon = 'settings';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /** @return array<Component> */
    protected function content(): array
    {
        $setting = self::setting();
        $viewer = $this->request()->user();
        $owned = $viewer !== null && $viewer->getKey() === $setting->owner_id;
        $who = $viewer instanceof User ? $viewer->name : 'nobody (signed out)';

        return [
            Section::make('Workspace settings')
                ->description('A form that commits without a page visit, twice over')
                ->aside([
                    Text::make($owned
                        ? sprintf('You are acting as %s, who owns this workspace, so a save is authorized.', $who)
                        : sprintf('You are acting as %s, who does NOT own this workspace, so a save is refused server side.', $who)),
                ])
                ->schema([self::form($setting)]),
        ];
    }

    /**
     * The schema, built once and reachable from the write controller. The controller builds the
     * same form it rendered: `validateSave()` reads which fields are writable and who may write
     * off the server's schema, so the declaration that drew the affordance guards the write.
     */
    public static function form(WorkspaceSetting $setting): Form
    {
        return Form::make(route('oriel-workspace-settings.store', $setting, absolute: false))
            ->saveUsing(route('oriel-workspace-settings.save', $setting, absolute: false), 'patch')
            // The per-record check, evaluated server side inside the boundary. `?->is()` returns
            // null for a signed-out reader, and the boundary treats anything but a literal true as
            // a refusal, so this fails closed.
            ->authorizeSaveUsing(fn (?User $viewer): ?bool => $viewer?->is($setting->owner))
            ->submitLabel('Save everything (a normal submit)')
            ->schema([
                Toggle::make('notifications_enabled')
                    ->label('Email notifications')
                    ->helperText('Commits the moment you flip it. No submit, no page visit.')
                    ->default((bool) $setting->notifications_enabled)
                    ->savesOnChange(),
                Section::make()
                    ->heading('Access')
                    ->description('Change both, then commit them together without leaving the page.')
                    ->columns(2)
                    ->schema([
                        Select::make('visibility')
                            ->label('Visibility')
                            ->options(['private' => 'Private', 'team' => 'Team', 'public' => 'Public'])
                            ->default((string) $setting->visibility),
                        TextInput::make('seat_limit')
                            ->label('Seat limit')
                            ->inputType('number')
                            ->default((string) $setting->seat_limit),
                    ])
                    ->footer([
                        Action::make('Save access')->savesForm()->button(),
                    ]),
                // The server's answer, made visible. Disabled, so it is the one field a reader
                // cannot type into, and it proves the boundary's second tier: the client posts it
                // with every body and the write drops it rather than refusing, so nothing the
                // server said comes back as something the reader wrote.
                TextInput::make('saved_at')
                    ->label('Last saved (from the server)')
                    ->helperText('Written by the response, never by you.')
                    ->disabled(),
            ]);
    }

    /**
     * The one workspace the demo drives: lowest id, so the seeded Design workspace (owned by
     * Olive) is the default and the second row stays the not-owned control.
     */
    public static function setting(): WorkspaceSetting
    {
        return WorkspaceSetting::query()->orderBy('id')->firstOrFail();
    }
}
