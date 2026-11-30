<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Text;

/**
 * FusedGroup: members drawn as one bordered control under one label and one error. Each group
 * carries a data-testid so the browser suite can measure the box the members share and where the
 * aggregated error lands.
 */
class OrielFusedGroupPage extends Page
{
    protected static ?string $title = 'Fused groups';

    protected static ?string $navigationLabel = 'Fused groups';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Form::make(route('oriel-fused-group.store', absolute: false))
                ->submitLabel('Save trip')
                ->schema([
                    FusedGroup::make([
                        TextInput::make('city')->label('City')->placeholder('City')->required(),
                        Select::make('country')->label('Country')->placeholder('Country')->options([
                            'lk' => 'Sri Lanka',
                            'in' => 'India',
                        ]),
                    ])
                        ->label('Location')
                        ->helperText('Where the trip starts.')
                        ->extraFieldWrapperAttributes(['data-testid' => 'fg-location']),
                    FusedGroup::make([
                        TextInput::make('area')->label('Area')->placeholder('Area')->columnSpan(2),
                        TextInput::make('zip')->label('ZIP')->placeholder('ZIP')->live(onBlur: true),
                        DatePicker::make('visit')->label('Visit date'),
                    ])
                        ->label('Address')
                        ->columns(['md' => 3])
                        ->belowErrorMessage([Text::make('Postcodes are five digits.')])
                        ->extraFieldWrapperAttributes(['data-testid' => 'fg-address']),
                    FusedGroup::make([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('to')->label('To'),
                    ])
                        ->label('Stay')
                        ->inlineLabel()
                        ->columns(['md' => 2])
                        ->extraFieldWrapperAttributes(['data-testid' => 'fg-stay']),
                ]),
        ];
    }
}
