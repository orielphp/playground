<?php

namespace App\Pages;

use Oriel\Oriel\Navigation\NavigationGroup;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A plain page's sub navigation (`getSubNavigation()`) in each of v5's three positions, chosen by
 * `?position=` (start, the default, end or top), with a group and a badge. The Blog's posts draw the
 * record sub navigation at the top.
 */
class OrielSubNavigationPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $title = 'Sub navigation';

    protected static ?string $navigationIcon = 'panels-top-left';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 500;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::tryFrom(request()->string('position')->toString()) ?? SubNavigationPosition::Start;
    }

    public function getSubNavigation(): array
    {
        $own = fn (SubNavigationPosition $position): NavigationItem => NavigationItem::make(ucfirst($position->value))
            ->url(route('oriel-sub-navigation', ['position' => $position->value], absolute: false))
            ->isActiveWhen(fn (): bool => static::getSubNavigationPosition() === $position);

        return [
            NavigationGroup::make('Position')->items(array_map($own, SubNavigationPosition::cases())),
            NavigationGroup::make('Related')->items([
                NavigationItem::make('Blog posts')->url('/blog/posts')->icon('newspaper')->badge('12', 'warning')->badgeTooltip('Three drafts'),
            ]),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return $this->withHeader([
            Section::make('The page\'s content')->schema([
                Text::make('The sub navigation draws beside this content at the start or the end, and above it at the top.'),
            ]),
        ]);
    }
}
