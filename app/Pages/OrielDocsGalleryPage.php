<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * The documentation's own examples, built as the pages write them, so docs/bin/screenshots.mjs has
 * something to photograph for options no other demo carries. Every action and the form post to a
 * route that only redirects back; nothing here reads or writes the database.
 */
class OrielDocsGalleryPage extends Page
{
    protected static ?string $title = 'Docs gallery';

    protected static ?string $navigationIcon = 'images';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 400;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $store = route('oriel-docs-gallery.store', absolute: false);

        return [
            Section::make('Button appearance')
                ->description('Action and action group trigger chrome')
                ->schema([
                    Action::make('Send invoice')
                        ->action($store)
                        ->icon('mail')
                        ->iconPosition(IconPosition::After),
                    Action::make('Mark as done')
                        ->action($store)
                        ->icon('check')
                        ->iconButton(),
                    Action::make('Publish')
                        ->action($store)
                        ->disabled()
                        ->tooltip('Add a title before publishing'),
                    Action::make('Start trial')
                        ->url('/oriel-docs-gallery')
                        ->size(Size::Large),
                    ActionGroup::make([
                        Action::make('Export CSV')->url('/oriel-docs-gallery'),
                    ])
                        ->label('Workspace settings')
                        ->icon('sliders-horizontal')
                        ->iconButton(),
                    ActionGroup::make([
                        Action::make('Send reminder')->action($store),
                    ])
                        ->tooltip('More actions')
                        ->extraAttributes(['data-testid' => 'gallery-group-tooltip']),
                    ActionGroup::make([
                        Action::make('Send reminder')->action($store),
                    ])
                        ->size('sm')
                        ->extraAttributes(['data-testid' => 'gallery-group-size']),
                    ActionGroup::make([
                        Action::make('Edit')->action($store)->color('gray'),
                        Action::make('Duplicate')->action($store)->color('gray'),
                        Action::make('Archive')->action($store)->color('gray'),
                    ])
                        ->label('Post actions')
                        ->buttonGroup(),
                ]),

            Section::make('Field options')
                ->description('Disabled options, affixes and item confirmations')
                ->schema([
                    Form::make($store)
                        ->submitLabel('Save')
                        ->schema([
                            Select::make('plan')
                                ->label('Plan')
                                ->options(['free' => 'Free', 'pro' => 'Pro', 'enterprise' => 'Enterprise'])
                                ->disableOptionWhen(fn (string $value): bool => $value === 'enterprise'),
                            TagsInput::make('keywords')
                                ->label('Keywords')
                                ->prefixIcon('hash')
                                ->suffix('max 5'),
                            // Affixed beside plain twins, so the browser suite can hold each box to its plain control's height.
                            TagsInput::make('topics')->label('Topics'),
                            Select::make('region')->label('Region')->options(['eu' => 'Europe', 'us' => 'Americas'])->prefixIcon('globe')->suffix('zone'),
                            Select::make('city')->label('City')->searchable()->options(['lisbon' => 'Lisbon', 'osaka' => 'Osaka']),
                            Select::make('timezone')->label('Timezone')->searchable()->options(['utc' => 'UTC', 'cet' => 'CET'])->prefix('GMT')->suffixIcon('clock'),
                            Repeater::make('members')
                                ->label('Members')
                                ->schema([TextInput::make('name')->label('Name')])
                                ->deleteAction(fn (Action $action): Action => $action
                                    ->requiresConfirmation()
                                    ->modalHeading('Remove this member?')
                                    ->modalSubmitActionLabel('Remove')),
                        ])
                        ->fill(['members' => [['name' => 'Ada Lovelace'], ['name' => 'Grace Hopper']]]),
                ]),
        ];
    }
}
