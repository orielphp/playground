<?php

namespace App\Pages;

use App\Schema\StatCard;
use App\Schema\UnregisteredNode;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielCheckPage extends Page
{
    protected static ?string $title = 'Oriel Check';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $coreVersion = InstalledVersions::getPrettyVersion('oriel/oriel');
        $rendererVersion = $this->rendererVersion();

        return [
            // The geometry control for the collapsible section: a heading and a
            // body, no footer() and no aside(), so the collapsed and expanded
            // padding here is what the users page's footer-bearing section is
            // measured against. Open by default, so the page still reports the
            // link versions and the palette at a glance.
            Section::make('Oriel link check')
                ->collapsible()
                ->schema([
                    Text::make("Core (oriel/oriel): {$coreVersion}")->color('gray')->key('core-version'),
                    Text::make("Renderer (@oriel/vue3): {$rendererVersion}")->color('gray')->key('renderer-version'),
                    Badge::make('Rendered by @oriel/vue3'),
                    Badge::make('Gray')->color('gray'),
                    Badge::make('Danger')->color('danger'),
                    Badge::make('Success')->color('success'),
                    Badge::make('Warning')->color('warning'),
                    Badge::make('Info')->color('info'),
                ]),
            // ADR-0077 D4, and this is a diagnostics page, so the tolerant
            // runtime's least pleasant branch belongs on it. The node below
            // has a type no renderer registers, deliberately. Until
            // 2026-09-08 a production build drew NOTHING for it and logged to
            // a console no reader opens, so a missing or misspelled
            // registration made a node silently disappear. It now says so.
            //
            // The message names no type here, which is the elected half of
            // D4: a wire type is a developer's identifier and the console
            // still carries it in both modes. Run the dev server instead of a
            // build and the same node names itself, which is the difference
            // this section exists to show.
            // ADR-0077 D3, and the registered sibling of the section below.
            // Both nodes here are declared by THIS application and rendered by
            // components THIS application registers; nothing about either
            // reaches the renderer package. The two surfaces are shown side by
            // side because they are the whole authoring API: StatCard extends
            // CustomComponent because the type earns typed setters, and the
            // callout goes through Custom because it appears once.
            //
            // The callout's body carries markup on purpose. It renders as those
            // characters rather than as an image, which is the property that
            // makes the hatch the sanctioned answer to "render my own thing"
            // rather than a markup channel under another name.
            Section::make('Application-owned components')
                ->description('Node types this application declares, rendered by components this application registers')
                ->schema([
                    Grid::make(2)->schema([
                        StatCard::make()
                            ->heading('Revenue')
                            ->value('$1,240')
                            ->trend('up', 12)
                            ->key('hatch-stat-card'),
                        Custom::make('playground:callout')
                            ->prop('tone', 'note')
                            ->prop('body', 'A prop is data: <img src=x onerror="alert(1)"> arrives as these characters.')
                            ->key('hatch-callout'),
                    ]),
                ]),
            Section::make('Tolerant runtime')
                ->description('What a reader sees when a node\'s component is missing')
                ->schema([
                    Text::make('The node below declares a type no renderer registers.')->color('gray'),
                    UnregisteredNode::make()->key('unrenderable-demo'),
                ]),
        ];
    }

    /**
     * Playground-only convenience: the linked renderer's version straight
     * from node_modules. Real apps would not report a frontend package
     * version from the server.
     */
    private function rendererVersion(): string
    {
        $manifest = base_path('node_modules/@oriel/vue3/package.json');

        if (! File::exists($manifest)) {
            return 'unknown';
        }

        return File::json($manifest)['version'] ?? 'unknown';
    }
}
