<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * A page that declares v5's `$maxContentWidth` as Full: the shell draws its main area at the whole
 * inset, where every other page keeps the shell's 7xl limit. Not in the navigation.
 */
class OrielContentWidthPage extends Page
{
    protected static ?string $title = 'Oriel Content Width';

    protected static ?string $navigationLabel = 'Content width';

    protected static bool $shouldRegisterNavigation = false;

    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Full width')
                ->description('This page declares Width::Full, so its content spans the whole inset.')
                ->schema([Text::make('Every other page keeps the shell\'s 7xl limit.')]),
        ];
    }
}
