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
 * ADR-0068: the non-navigating save demo.
 *
 * Two triggers on ONE endpoint, which is the shape D1 elected. The toggle commits
 * the moment it is flipped (the consumer's settings-toggle consumer), and the access
 * section's own button commits without navigating (the consumer's per-tab save, its
 * judging Next/Previous, and its checkout apply are all this shape). Both send the
 * SAME body a submit sends, so the same FormRequest validates all three paths.
 *
 * The form ALSO keeps its ordinary submit, deliberately. the consumer's entry form has
 * both, and a demo where the non-navigating save replaced the submit would not show
 * that the two coexist on one form without competing for its state.
 *
 * The visible reader is chosen with `?as=owner@example.com` (ActingAsDemoUser),
 * because these pages are public and D3's boundary needs someone to authorize. The
 * second seeded workspace has a DIFFERENT owner, so the refusal has a positive
 * control rather than passing on a feature that never worked.
 */
class OrielWorkspaceSettingsPage extends Page
{
    protected static ?string $title = 'Oriel Workspace Settings';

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
     * The schema, built once and reachable from the write controller.
     *
     * THE CONTROLLER BUILDS THE SAME FORM IT RENDERED, and that is the whole
     * mechanism rather than a convenience: `validateSave()` reads which fields are
     * writable and who may write them off the SERVER'S schema, so the declaration
     * that drew the affordance is the declaration that guards the write. Two
     * copies could drift; one cannot.
     */
    public static function form(WorkspaceSetting $setting): Form
    {
        return Form::make(route('oriel-workspace-settings.store', $setting, absolute: false))
            ->saveUsing(route('oriel-workspace-settings.save', $setting, absolute: false), 'patch')
            // D3: the per-record check, evaluated server side inside the boundary.
            // A signed-out reader gets null from the `?->` chain, and the boundary
            // treats anything other than a literal true as a refusal, so this fails
            // closed without the closure having to say so.
            // `?->is()` rather than a key comparison, deliberately: it returns NULL for
            // a signed-out reader rather than false, which is the exact shape the
            // security audit's M2 pattern warns about and the exact shape the
            // boundary treats as a refusal. Written the safe way round, the author
            // gets fail-closed behaviour without having to think about it.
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
                // The server's ANSWER, made visible. It is disabled, which does two
                // jobs at once: it is the only field a reader cannot type into, and
                // it proves the boundary's second tier — the client posts it with
                // every body (its value is in the form's state) and the write drops
                // it rather than refusing, so nothing the server said ever comes
                // back as something the reader wrote.
                TextInput::make('saved_at')
                    ->label('Last saved (from the server)')
                    ->helperText('Written by the response, never by you.')
                    ->disabled(),
            ]);
    }

    /**
     * The one workspace the demo drives. Lowest id, so the seeded "Design
     * workspace" (owned by Olive) is the default and the second seeded row stays
     * available as the not-owned control.
     */
    public static function setting(): WorkspaceSetting
    {
        return WorkspaceSetting::query()->orderBy('id')->firstOrFail();
    }
}
