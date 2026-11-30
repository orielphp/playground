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

    protected static ?string $navigationLabel = 'Parent data';

    protected static ?string $navigationIcon = 'zap';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 300;

    /**
     * Actions nested inside a modal read what the reader has typed there. One reads it as its own
     * modal opens, one validates it before writing, and one fills a field back. One validates it
     * before its own modal opens, in mountUsing(), and so does a confirmation, which has no form of
     * its own.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Nested actions read their parent')
                ->description('What is typed in a modal reaches the actions drawn inside it')
                ->schema([
                    Text::make('Open the modal and type a title. "Suggest a code" opens with a prefix taken from that title and fills the code back in; "Save as draft" validates the title before it saves anything, and reports a problem on the title field itself. "Request a review" checks the title before its own modal opens, and does not open at all while the title is missing. "Share the plan" asks for a confirmation, and checks the title the same way before it asks.'),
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
                Action::make('Request a review')
                    ->key('request-review')
                    ->color('gray')
                    ->action(route('oriel-parent-data.review', absolute: false))
                    ->modalDescription('A reviewer is asked to look over the task you are planning.')
                    ->mountUsing(fn (MountedAction $parentAction) => $parentAction->getValidatedData())
                    ->schema([
                        TextInput::make('reviewer')->label('Reviewer')->required()->maxLength(40),
                        TextInput::make('subject')
                            ->label('Subject')
                            ->required()
                            ->maxLength(100)
                            ->default(fn (?MountedAction $parentAction): string => self::subjectFor($parentAction?->getRawData()['title'] ?? null)),
                    ]),
                Action::make('Share the plan')
                    ->key('share-plan')
                    ->color('gray')
                    ->action(route('oriel-parent-data.share', absolute: false))
                    ->requiresConfirmation()
                    ->modalHeading('Share this plan?')
                    ->modalDescription('The team is told about the task you are planning.')
                    ->modalSubmitActionLabel('Share')
                    ->mountUsing(fn (MountedAction $parentAction) => $parentAction->getValidatedData()),
            ]);
    }

    public static function subjectFor(mixed $title): string
    {
        return 'Review: '.(is_string($title) ? trim($title) : '');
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
