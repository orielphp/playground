<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * App-defined color names, drawn from the tokens in resources/css/app.css: `brand` has the two
 * required tokens, `ember` also the optional text token, and `ghost` has none, so it falls back.
 * Not in the navigation.
 */
class OrielCustomColorPage extends Page
{
    protected static ?string $title = 'Oriel Custom Color';

    protected static ?string $navigationLabel = 'Custom color';

    protected static bool $shouldRegisterNavigation = false;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Custom colors')->level(1),

            Badge::make('Brand badge')->color('brand'),

            Action::make('Brand action')->color('brand')->url('/oriel-custom-color'),

            Text::make('Brand text')->color('brand'),

            Text::make('Ember text')->color('ember'),

            Badge::make('Ghost badge')->color('ghost'),

            Table::make('custom-color')
                ->query(Project::query())
                ->columns([
                    TextColumn::make('name')->label('Project')->color('brand'),
                ]),
        ];
    }
}
