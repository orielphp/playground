<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The inlineLabel() cascade: one call on the section, every field under it draws its label in a
 * column beside the control, and one field opts out. A checkbox list and a repeatable entry
 * draw it; a repeater keeps its label above, and its own setting is not sent to the renderer.
 * Each field carries a data-testid so the browser suite can measure where its label and control
 * actually sit.
 */
class OrielInlineLabelPage extends Page
{
    protected static ?string $title = 'Inline labels';

    protected static ?string $navigationIcon = 'tag';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Account')
                ->description('inlineLabel() on the section reaches every field in it')
                ->inlineLabel()
                ->schema([
                    Form::make(route('oriel-inline-label.store', absolute: false))
                        ->submitLabel('Save account')
                        ->schema([
                            TextInput::make('name')
                                ->label('Full name')
                                ->required()
                                ->hint('As on your passport')
                                ->helperText('Shown on invoices.')
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-name']),
                            TextInput::make('email')
                                ->label('Email address')
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-email']),
                            Select::make('topic')
                                ->label('Topic')
                                ->options(['billing' => 'Billing', 'support' => 'Support'])
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-topic']),
                            Toggle::make('newsletter')
                                ->label('Newsletter')
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-newsletter']),
                            Checkbox::make('terms')
                                ->label('I accept the terms')
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-terms']),
                            CheckboxList::make('interests')
                                ->label('Interests')
                                ->options(['music' => 'Music', 'film' => 'Film', 'books' => 'Books'])
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-interests']),
                            Textarea::make('bio')
                                ->label('Short biography')
                                ->hiddenLabel()
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-bio']),
                            TextInput::make('company')
                                ->label('The registered name of the company this account is billed to on every invoice')
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-long']),
                            // inlineLabel(false) opts these out of the section's columns:
                            // inline(false) stacks a toggle's or a checkbox's label above its
                            // control, and rows() sets a textarea's height from one line up.
                            Toggle::make('alerts')
                                ->label('Email me when a project changes hands')
                                ->inline(false)
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'st-toggle']),
                            Checkbox::make('consent')
                                ->label('I agree to be contacted about this account')
                                ->inline(false)
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'st-checkbox']),
                            Textarea::make('one_line')
                                ->label('One line')
                                ->rows(1)
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'st-rows-1']),
                            Textarea::make('two_lines')
                                ->label('Two lines')
                                ->rows(2)
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'st-rows-2']),
                            Textarea::make('four_lines')
                                ->label('Four lines')
                                ->rows(4)
                                ->inlineLabel(false)
                                ->extraFieldWrapperAttributes(['data-testid' => 'st-rows-4']),
                            Repeater::make('addresses')
                                ->label('Addresses')
                                ->defaultItems(1)
                                ->schema([TextInput::make('street')->label('Street')->inlineLabel(false)]),
                        ]),
                ]),

            Section::make('Record')
                ->schema([
                    Infolist::make()
                        ->inlineLabel()
                        ->record([
                            'name' => 'Ada Lovelace',
                            'role' => 'Administrator',
                            'steps' => [['label' => 'Draft'], ['label' => 'Review']],
                        ])
                        ->schema([
                            TextEntry::make('name')->label('Name'),
                            TextEntry::make('role')->label('Role')->inlineLabel(false),
                            RepeatableEntry::make('steps')
                                ->label('Steps')
                                ->extraEntryWrapperAttributes(['data-testid' => 'il-steps'])
                                ->schema([TextEntry::make('label')->label('Step')->inlineLabel(false)]),
                            RepeatableEntry::make('steps')
                                ->label('Steps stacked')
                                ->inlineLabel(false)
                                ->extraEntryWrapperAttributes(['data-testid' => 'il-steps-stacked'])
                                ->schema([TextEntry::make('label')->label('Step')->inlineLabel(false)]),
                        ]),
                ]),
        ];
    }
}
