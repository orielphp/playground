<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\RichContent\TextColor;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The rich editor's tail on one form. Text colours with a palette of the page's own and a
 * custom picker, the heading levels, highlight, small, lead, details and columns, resizable
 * images with alt editing, and a sticky toolbar and panels. Nothing here touches the database:
 * a save keeps the content in the session, and the section beneath shows it through `html()`,
 * the display door, with the same palette.
 */
class OrielRichTailPage extends Page
{
    protected static ?string $title = 'Oriel Rich Tail';

    protected static ?string $navigationLabel = 'Rich editor tail';

    protected static ?string $navigationIcon = 'pilcrow';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    public const SESSION_KEY = 'oriel-rich-tail.body';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // Uncontained, because a sticky toolbar needs an ancestor that does not clip overflow
            // and a card does.
            Section::make('Editor')
                ->contained(false)
                ->description('Every tail tool on one toolbar, the toolbar and its panels held in view')
                ->schema([self::form()]),
            Section::make('Displayed')
                ->description('The saved content, read back through the display door')
                ->schema([self::display()]),
        ];
    }

    /**
     * One palette for the editor and the display, so the two cannot drift.
     *
     * @return array<string, TextColor>
     */
    public static function palette(): array
    {
        return [
            'brand' => TextColor::make('Brand', '#0b5cad', '#7ab8ff'),
            'red' => TextColor::getDefaults()['red'],
            'blue' => TextColor::getDefaults()['blue'],
        ];
    }

    public static function editor(): RichEditor
    {
        return RichEditor::make('body')
            ->label('Body')
            ->placeholder('Write something, then try the colour, columns and details tools.')
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'link', 'textColor', 'highlight', 'small'],
                ['h2', 'h3', 'h4', 'h5', 'h6', 'lead'],
                ['alignStart', 'alignCenter', 'alignEnd'],
                ['blockquote', 'codeBlock', 'bulletList', 'orderedList', 'details', 'grid', 'gridDelete'],
                ['table', 'attachFiles'],
                ['undo', 'redo'],
            ])
            ->textColors(self::palette())
            ->customTextColors()
            ->resizableImages()
            ->editableImageAlt()
            ->stickyToolbar()
            ->stickyPanels()
            ->stickyOffset('1rem')
            // The state is the stored HTML, so the rule bounds the markup, tags included.
            ->rules(['nullable', 'string', 'max:50000'])
            ->uploadingFileMessage('Uploading the picture')
            ->fileAttachmentsUsing('/oriel-projects/rich/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
            ->fileAttachmentsMaxSize(2048)
            ->fileAttachmentsDisk('local')
            ->fileAttachmentsDirectory('rich-attachments')
            ->fileAttachmentsVisibility('private');
    }

    public static function form(): Form
    {
        return Form::make(route('oriel-rich-tail.store', absolute: false))
            ->submitLabel('Save content')
            ->schema([self::editor()])
            ->fill(['body' => self::current()]);
    }

    public static function display(): Infolist
    {
        return Infolist::make()
            ->record(['body' => self::current()])
            ->schema([
                TextEntry::make('body')->label('Saved content')->html()->textColors(self::palette()),
            ]);
    }

    /** The saved content, or the sample that shows every tool at work. */
    public static function current(): string
    {
        $saved = session(self::SESSION_KEY);

        return is_string($saved) ? $saved : self::sample();
    }

    public static function sample(): string
    {
        return '<h2>Release notes</h2>'
            .'<div class="oriel-lead"><p>The tail of the rich editor, with <span class="oriel-color" data-color="brand">brand colour</span>, <mark>highlight</mark> and <small>small print</small>.</p></div>'
            .'<h4>Heading four</h4><h5>Heading five</h5><h6>Heading six</h6>'
            .'<p>A <span class="oriel-color" data-color="red">red word</span> and a <span class="oriel-color" data-color="blue">blue word</span>.</p>'
            .'<div class="oriel-grid" data-cols="3" data-from-breakpoint="md">'
            .'<div class="oriel-grid-col" data-col-span="1"><p>First column</p></div>'
            .'<div class="oriel-grid-col" data-col-span="2"><p>Second column, twice as wide</p></div>'
            .'</div>'
            .'<details><summary>More detail</summary><div data-type="detailsContent"><p>Hidden until opened.</p></div></details>'
            .'<p><img src="/favicon.svg" alt="The playground logo" width="96" height="96"></p>';
    }
}
