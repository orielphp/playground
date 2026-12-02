<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Section;

class OrielItemFlagsPage extends Page
{
    protected static ?string $title = 'Oriel Item Flags';

    protected static ?string $navigationLabel = 'Item flags';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * One field per state of the item-container flags, each filled so its controls paint.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Form::make(route('oriel-item-flags.store', absolute: false))
                ->submitLabel('Save')
                ->schema([
                    Section::make('Repeater')->schema([
                        Repeater::make('agenda')
                            ->label('Agenda')
                            ->schema([TextInput::make('topic')->label('Topic')])
                            ->reorderableWithButtons(),
                        Repeater::make('roster')
                            ->label('Roster')
                            ->helperText('A fixed list: moved with the buttons only, nothing added or removed.')
                            ->schema([TextInput::make('name')->label('Name')])
                            ->reorderableWithButtons()
                            ->reorderableWithDragAndDrop(false)
                            ->addable(false)
                            ->deletable(false),
                        Repeater::make('pinned')
                            ->label('Pinned links')
                            ->hint('Up to five')
                            ->hintIcon('info', 'About the limit')
                            ->schema([TextInput::make('url')->label('Link')])
                            ->reorderable(false),
                        Repeater::make('tags')
                            ->label('Tags')
                            ->simple(TextInput::make('tag')->label('Tag'))
                            ->reorderableWithButtons(),
                        Repeater::make('costs')
                            ->label('Costs')
                            ->schema([TextInput::make('item')->label('Item'), TextInput::make('amount')->label('Amount')])
                            ->table([TableColumn::make('Item'), TableColumn::make('Amount')->alignment('end')->width('8rem')])
                            ->reorderableWithButtons()
                            ->deletable(false),
                        Repeater::make('archived')
                            ->label('Archived steps')
                            ->schema([TextInput::make('step')->label('Step')])
                            ->reorderableWithButtons()
                            ->disabled(),
                    ]),
                    Section::make('Builder')->schema([
                        Builder::make('page')
                            ->label('Page')
                            ->hint('Blocks keep their order')
                            ->hintIcon('info', 'About the order')
                            ->blocks([
                                Block::make('heading')->label('Heading')->icon('type')->schema([TextInput::make('text')->label('Text')]),
                                Block::make('paragraph')->label('Paragraph')->icon('text')->schema([Textarea::make('body')->label('Body')]),
                            ])
                            ->blockIcons()
                            ->reorderableWithButtons()
                            ->deletable(false),
                        Builder::make('frozen')
                            ->label('Frozen page')
                            ->blocks([
                                Block::make('heading')->label('Heading')->schema([TextInput::make('text')->label('Text')]),
                            ])
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->blockLabels(false),
                    ]),
                ])
                ->fill([
                    'agenda' => [['topic' => 'Welcome'], ['topic' => 'Roadmap'], ['topic' => 'Questions']],
                    'roster' => [['name' => 'Ada'], ['name' => 'Grace'], ['name' => 'Linus']],
                    'pinned' => [['url' => 'https://example.com/docs'], ['url' => 'https://example.com/status']],
                    'tags' => ['alpha', 'beta', 'gamma'],
                    'costs' => [['item' => 'Venue', 'amount' => '1200'], ['item' => 'Catering', 'amount' => '800']],
                    'archived' => [['step' => 'Draft'], ['step' => 'Review']],
                    'page' => [
                        ['type' => 'heading', 'data' => ['text' => 'Launch notes']],
                        ['type' => 'paragraph', 'data' => ['body' => 'What shipped this week.']],
                    ],
                    'frozen' => [['type' => 'heading', 'data' => ['text' => 'Kept as written']]],
                ]),
        ];
    }
}
