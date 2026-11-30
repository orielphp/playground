<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\SubNavigation;
use Oriel\Oriel\Schema\Components\Text;

/**
 * Record sub navigation in each of v5's three positions, chosen by `?position=` (start, the
 * default, end or top): the Blog's posts draw it at the top, and this page shows the other two.
 */
class OrielSubNavigationPage extends Page
{
    protected static ?string $title = 'Sub navigation';

    protected static ?string $navigationIcon = 'panels-top-left';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 500;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $position = SubNavigationPosition::tryFrom($this->request()->string('position')->toString()) ?? SubNavigationPosition::Start;
        $items = array_map(fn (SubNavigationPosition $each): array => [
            'label' => ucfirst($each->value),
            'url' => route('oriel-sub-navigation', ['position' => $each->value], absolute: false),
            ...($each === $position ? ['active' => true] : []),
        ], SubNavigationPosition::cases());

        return [SubNavigation::make($items, $position)->schema([
            Section::make('The page\'s content')->schema([
                Text::make('The sub navigation draws beside this content at the start or the end, and above it at the top.'),
            ]),
        ])];
    }
}
