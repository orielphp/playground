<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The inlineLabel() cascade: one call on the section, every field under it draws its label in a
 * column beside the control, and one field opts out. Each field carries a data-testid so the
 * browser suite can measure where its label and control actually sit.
 */
class OrielInlineLabelPage extends Page
{
    protected static ?string $title = 'Inline labels';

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
                            Textarea::make('bio')
                                ->label('Short biography')
                                ->hiddenLabel()
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-bio']),
                            TextInput::make('company')
                                ->label('The registered name of the company this account is billed to on every invoice')
                                ->extraFieldWrapperAttributes(['data-testid' => 'il-long']),
                        ]),
                ]),

            Section::make('Record')
                ->schema([
                    Infolist::make()
                        ->inlineLabel()
                        ->record(['name' => 'Ada Lovelace', 'role' => 'Administrator'])
                        ->schema([
                            TextEntry::make('name')->label('Name'),
                            TextEntry::make('role')->label('Role')->inlineLabel(false),
                        ]),
                ]),
        ];
    }
}
