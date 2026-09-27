<?php

namespace App\Pages;

use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielParentDataPage extends Page
{
    protected static ?string $title = 'Oriel Parent Data';

    /**
     * ADR-0113: actions nested inside a modal read what the reader has typed there. One reads it
     * as its own modal opens, one validates it before writing, and one fills a field back.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Nested actions read their parent')
                ->description('What is typed in a modal reaches the actions drawn inside it')
                ->schema([
                    Text::make('Open the modal and type a title. "Suggest a code" opens with a prefix taken from that title and fills the code back in; "Save as draft" validates the title before it saves anything, and reports a problem on the title field itself.'),
                    self::planAction(),
                ]),
        ];
    }

    /** The one declaration the page draws and every handler names as the parent. */
    public static function planAction(): Action
    {
        return Action::make('Plan a task')
            ->key('plan-task')
            ->action(route('oriel-parent-data.plan', absolute: false))
            ->modalDescription('The task is added to the Renderer audit project.')
            ->schema([
                TextInput::make('title')->label('Title')->required()->maxLength(80),
                TextInput::make('code')->label('Code')->maxLength(12),
            ])
            ->extraModalFooterActions([
                Action::make('Suggest a code')
                    ->key('suggest-code')
                    ->color('gray')
                    ->action(route('oriel-parent-data.code', absolute: false))
                    ->modalDescription('The prefix starts from the title you typed.')
                    ->schema([
                        TextInput::make('prefix')
                            ->label('Prefix')
                            ->required()
                            ->maxLength(4)
                            ->default(fn (?MountedAction $parentAction): string => self::prefixFor($parentAction?->getRawData()['title'] ?? null)),
                    ]),
                Action::make('Save as draft')
                    ->key('save-draft')
                    ->color('gray')
                    ->action(route('oriel-parent-data.draft', absolute: false)),
            ]);
    }

    /** Up to three initials, `TSK` with nothing to take them from. */
    public static function prefixFor(mixed $title): string
    {
        $initials = collect(preg_split('/\s+/', is_string($title) ? trim($title) : '') ?: [])
            ->filter()
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->take(3)
            ->implode('');

        return $initials === '' ? 'TSK' : $initials;
    }
}
