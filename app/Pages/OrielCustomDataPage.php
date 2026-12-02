<?php

namespace App\Pages;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A table fed by a records() closure. The catalogue stands in for a remote API, and the closure
 * searches, filters, sorts and pages on its own from the state the table validated. Nothing here
 * touches the database.
 */
class OrielCustomDataPage extends Page
{
    protected static ?string $title = 'Oriel Custom Data';

    protected static ?string $navigationLabel = 'Custom data';

    protected static ?string $navigationIcon = 'database';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Custom data')->level(1),

            Text::make('This catalogue is not a database table. The table reads your sort, search, filter and page, checks each against what it declares, and hands them to a closure that fetches one page, the way a client for a remote API would.'),

            Section::make('Library catalogue')
                ->description('Tick titles on more than one page, then reserve them together.')
                ->schema([self::catalogueTable()]),

            Section::make('Shelf in hand')
                ->description('A records() array: these rows were built before the page drew, so they all sit on its one page.')
                ->schema([self::shelfTable()]),
        ];
    }

    /**
     * The static source beside the closure: request-blind, one page. It holds more rows than its
     * page size, so its summary shows the page counting every row it draws.
     */
    public static function shelfTable(): Table
    {
        return Table::make('shelf')
            ->queryStringIdentifier('shelf')
            ->records(array_slice(self::catalogue(), 7, 6))
            ->columns([
                // Searchable, sortable and filtered as declared, yet drawn with no search, filter, sort or page size control: an
                // array is built before the request is read, so none of them would change a row (ADR-0011 D2 and D11).
                TextColumn::make('title')->label('Title')->sortable()->searchable(),
                TextColumn::make('author')->label('Author'),
            ])
            ->filters([SelectFilter::make('author')->options(collect(array_column(array_slice(self::catalogue(), 7, 6), 'author', 'author'))->sort()->all())])
            ->defaultPaginationPageOption(5)
            // A bulk action acts on every row selected, whatever search the address carries.
            ->toolbarActions([
                BulkAction::make('Shelve')->key('shelve')
                    ->action(fn (Collection $records) => Notification::make()->title('Shelved '.$records->count().' books')->success()->send()),
            ])
            // A row modal built from the row's array, as v5's custom data table hands $record to it.
            ->recordActions([
                Action::make('Details')->key('details')->icon('info')->color('gray')
                    ->schema(fn (array $record): array => [
                        TextInput::make('title')->label('Title')->default($record['title'])->disabled(),
                        TextInput::make('author')->label('Author')->default($record['author'])->disabled(),
                    ])
                    ->modalSubmitActionLabel('Done')
                    ->action(fn (array $record) => Notification::make()->title('Checked '.$record['title'])->success()->send()),
            ]);
    }

    /**
     * The shared factory the page and the reserve route both build from, so the
     * selection resolves against the same declaration that drew the table.
     */
    public static function catalogueTable(): Table
    {
        return Table::make('catalogue')
            ->records(function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
                $rows = self::matching($search, $filters, $sortColumn, $sortDirection);

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
            })
            ->columns([
                TextColumn::make('title')->label('Title')->sortable()->searchable(),
                TextColumn::make('author')->label('Author')->sortable(),
                TextColumn::make('genre')->label('Genre')->badge(),
                TextColumn::make('year')->label('Year')->sortable(),
            ])
            ->defaultSort('title')
            ->filters([
                SelectFilter::make('genre')->options(collect(array_column(self::catalogue(), 'genre', 'genre'))->sort()->all()),
            ])
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5)
            ->selectCurrentPageOnly()
            // A selection that spans pages resolves here, against the source
            // itself, because the closure above only ever returns one page.
            ->resolveSelectedRecordsUsing(fn (array $keys): array => array_values(array_filter(
                self::catalogue(),
                fn (array $book): bool => in_array($book['_key'], $keys, true),
            )))
            ->toolbarActions([
                BulkAction::make('Reserve')->action(route('oriel-custom-data.reserve')),
            ]);
    }

    /**
     * What the remote API would do with the query it was sent.
     *
     * @param  array<string, mixed>|null  $filters
     * @return Collection<int, array{_key: string, title: string, author: string, genre: string, year: int}>
     */
    private static function matching(?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection): Collection
    {
        $genre = Arr::get($filters ?? [], 'genre.value');

        return collect(self::catalogue())
            ->when($search !== null, fn (Collection $books): Collection => $books->filter(
                fn (array $book): bool => str_contains(mb_strtolower($book['title']), mb_strtolower((string) $search)),
            ))
            ->when(is_string($genre), fn (Collection $books): Collection => $books->where('genre', $genre))
            ->when($sortColumn, fn (Collection $books, string $column): Collection => $books->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, $sortDirection === 'desc'))
            ->values();
    }

    /**
     * @return list<array{_key: string, title: string, author: string, genre: string, year: int}>
     */
    private static function catalogue(): array
    {
        return [
            ['_key' => 'bk-01', 'title' => 'A Wizard of Earthsea', 'author' => 'Ursula K. Le Guin', 'genre' => 'Fantasy', 'year' => 1968],
            ['_key' => 'bk-02', 'title' => 'Beloved', 'author' => 'Toni Morrison', 'genre' => 'Literary', 'year' => 1987],
            ['_key' => 'bk-03', 'title' => 'Brave New World', 'author' => 'Aldous Huxley', 'genre' => 'Science fiction', 'year' => 1932],
            ['_key' => 'bk-04', 'title' => 'Dune', 'author' => 'Frank Herbert', 'genre' => 'Science fiction', 'year' => 1965],
            ['_key' => 'bk-05', 'title' => 'Emma', 'author' => 'Jane Austen', 'genre' => 'Classic', 'year' => 1815],
            ['_key' => 'bk-06', 'title' => 'Frankenstein', 'author' => 'Mary Shelley', 'genre' => 'Classic', 'year' => 1818],
            ['_key' => 'bk-07', 'title' => 'Gilead', 'author' => 'Marilynne Robinson', 'genre' => 'Literary', 'year' => 2004],
            ['_key' => 'bk-08', 'title' => 'Hyperion', 'author' => 'Dan Simmons', 'genre' => 'Science fiction', 'year' => 1989],
            ['_key' => 'bk-09', 'title' => 'Jane Eyre', 'author' => 'Charlotte Brontë', 'genre' => 'Classic', 'year' => 1847],
            ['_key' => 'bk-10', 'title' => 'Kindred', 'author' => 'Octavia E. Butler', 'genre' => 'Science fiction', 'year' => 1979],
            ['_key' => 'bk-11', 'title' => 'Middlemarch', 'author' => 'George Eliot', 'genre' => 'Classic', 'year' => 1871],
            ['_key' => 'bk-12', 'title' => 'Mrs Dalloway', 'author' => 'Virginia Woolf', 'genre' => 'Literary', 'year' => 1925],
            ['_key' => 'bk-13', 'title' => 'Neuromancer', 'author' => 'William Gibson', 'genre' => 'Science fiction', 'year' => 1984],
            ['_key' => 'bk-14', 'title' => 'Piranesi', 'author' => 'Susanna Clarke', 'genre' => 'Fantasy', 'year' => 2020],
            ['_key' => 'bk-15', 'title' => 'Rebecca', 'author' => 'Daphne du Maurier', 'genre' => 'Classic', 'year' => 1938],
            ['_key' => 'bk-16', 'title' => 'Solaris', 'author' => 'Stanisław Lem', 'genre' => 'Science fiction', 'year' => 1961],
            ['_key' => 'bk-17', 'title' => 'The Hobbit', 'author' => 'J. R. R. Tolkien', 'genre' => 'Fantasy', 'year' => 1937],
            ['_key' => 'bk-18', 'title' => 'The Left Hand of Darkness', 'author' => 'Ursula K. Le Guin', 'genre' => 'Science fiction', 'year' => 1969],
            ['_key' => 'bk-19', 'title' => 'The Remains of the Day', 'author' => 'Kazuo Ishiguro', 'genre' => 'Literary', 'year' => 1989],
            ['_key' => 'bk-20', 'title' => 'Wolf Hall', 'author' => 'Hilary Mantel', 'genre' => 'Literary', 'year' => 2009],
        ];
    }
}
