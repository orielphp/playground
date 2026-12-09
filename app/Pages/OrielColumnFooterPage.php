<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A features by plans matrix whose last row holds controls that act on a whole column (ADR-0174):
 * "Enable all" and "Disable all" under the Pro plan, and a note under the feature names. The
 * state lives in the reader's session, so the demo writes no table.
 */
class OrielColumnFooterPage extends Page
{
    protected static ?string $title = 'Oriel Column Footer';

    protected static ?string $navigationLabel = 'Column footer';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    public const string SESSION_KEY = 'oriel-column-footer.pro';

    private const array FEATURES = ['Exports', 'Audit log', 'Single sign on'];

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Plans')->level(1),
            self::table(),
        ];
    }

    public static function table(): Table
    {
        return Table::make('plans')
            ->columns([
                TextColumn::make('feature')->footer([Text::make('Whole plan')]),
                CheckboxColumn::make('plan_pro')->label('Pro')->alignCenter()->footer([
                    Action::make('Enable all')->key('enable-all')->outlined()->action(fn () => self::setAllPro(true)),
                    Action::make('Disable all')->key('disable-all')->outlined()->action(fn () => self::setAllPro(false)),
                ]),
                CheckboxColumn::make('plan_team')->label('Team')->alignCenter(),
            ])
            ->records(fn (): array => array_map(
                fn (string $feature): array => ['_key' => $feature, 'feature' => $feature, 'plan_pro' => self::pro()[$feature], 'plan_team' => true],
                self::FEATURES,
            ));
    }

    /**
     * @return array<string, bool>
     */
    public static function pro(): array
    {
        /** @var array<string, bool> */
        return session(self::SESSION_KEY, array_fill_keys(self::FEATURES, false));
    }

    private static function setAllPro(bool $enabled): void
    {
        session([self::SESSION_KEY => array_fill_keys(self::FEATURES, $enabled)]);
    }
}
