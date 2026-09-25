<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\Behavior;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\PipsMode;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;

class OrielSliderPage extends Page
{
    protected static ?string $title = 'Oriel Slider';

    /**
     * The slider (ADR-0105), v5's field drawn by noUiSlider behind one adapter.
     * Each slider below shows a different part of it, and between them they
     * reach every option family the build hands noUiSlider: a range of two
     * handles with a filled middle, pips at set values and a minimum gap; a
     * stepped single handle with pips on its steps; a decimal one held off
     * its ends by padding; a vertical one; and a disabled one.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Trip preferences')
                ->description('Sliders, one field type with thirteen option families')
                ->schema([self::preferencesForm()]),
        ];
    }

    public static function preferencesForm(): Form
    {
        return Form::make(route('oriel-slider.store', absolute: false))
            ->submitLabel('Save preferences')
            ->schema([
                Slider::make('budget')
                    ->label('Nightly budget')
                    ->helperText('Drag either end, or the filled middle to move both.')
                    ->range(0, 1000)
                    ->step(50)
                    ->default([200, 700])
                    ->fillTrack([false, true, false])
                    ->behavior([Behavior::Tap, Behavior::Drag])
                    ->tooltips()
                    ->pips(PipsMode::Values, density: 5)
                    ->pipsValues([0, 250, 500, 750, 1000])
                    ->minDifference(100),
                // An author rule composed after v5's own (ADR-0073), so an
                // untouched submit is refused under the slider.
                Slider::make('rating')
                    ->label('Minimum rating')
                    ->range(0, 5)
                    ->step(1)
                    ->fillTrack()
                    ->tooltips()
                    ->pips(PipsMode::Steps)
                    ->rule('gte:1')
                    ->validationMessages(['gte' => 'Choose at least one star.']),
                Slider::make('distance')
                    ->label('Distance from the centre')
                    ->helperText('In kilometres. The first and last kilometre are out of reach.')
                    ->range(0, 20)
                    ->decimalPlaces(1)
                    ->rangePadding(1)
                    ->fillTrack(),
                Grid::make(2)->schema([
                    Slider::make('temperature')
                        ->label('Pool temperature')
                        ->range(20, 32)
                        ->step(1)
                        ->default(26)
                        ->vertical()
                        ->fillTrack()
                        ->tooltips()
                        ->pips(PipsMode::Range, density: 25),
                    Slider::make('nights')
                        ->label('Nights')
                        ->helperText('Fixed by the booking you are editing.')
                        ->range(1, 14)
                        ->step(1)
                        ->default(3)
                        ->fillTrack()
                        ->disabled(),
                ]),
            ]);
    }
}
