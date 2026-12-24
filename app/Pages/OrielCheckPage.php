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

    protected static ?string $navigationLabel = 'Check';

    protected static ?int $navigationSort = 500;

    protected static ?string $navigationGroup = 'Components';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $coreVersion = InstalledVersions::getPrettyVersion('oriel/oriel');
        $rendererVersion = $this->rendererVersion();

        return [
            // The geometry control for the collapsible section: a heading and a body, no footer()
            // or aside(), so its collapsed and expanded padding is what the users page's
            // footer-bearing section is measured against. Open by default, so the page reports the
            // link versions and palette at a glance.
            Section::make('Oriel link check')
                ->collapsible()
                ->schema([
                    Text::make("Core (oriel/oriel): {$coreVersion}")->color('gray')->key('core-version'),
                    Text::make("Renderer (@orielphp/vue3): {$rendererVersion}")->color('gray')->key('renderer-version'),
                    Badge::make('Rendered by @orielphp/vue3'),
                    Badge::make('Gray')->color('gray'),
                    Badge::make('Danger')->color('danger'),
                    Badge::make('Success')->color('success'),
                    Badge::make('Warning')->color('warning'),
                    Badge::make('Info')->color('info'),
                ]),
            // Both nodes are declared by this application and rendered by components it registers;
            // nothing reaches the renderer package. Side by side because they are the whole
            // authoring API: StatCard extends CustomComponent because the type earns typed
            // setters, and the callout uses Custom because it appears once.
            //
            // The callout's body carries markup on purpose: it renders as characters, which is
            // what makes the hatch the sanctioned answer to "render my own thing" rather than a
            // markup channel.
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
            // A node whose type no renderer registers, deliberately: a production build says so
            // instead of drawing nothing. The message names no type (the console carries it); the
            // dev server names it.
            Section::make('Tolerant runtime')
                ->description('What a reader sees when a node\'s component is missing')
                ->schema([
                    Text::make('The node below declares a type no renderer registers.')->color('gray'),
                    UnregisteredNode::make()->key('unrenderable-demo'),
                ]),
        ];
    }

    /**
     * Playground-only convenience: the installed renderer's version straight
     * from node_modules. Real apps would not report a frontend package
     * version from the server.
     */
    private function rendererVersion(): string
    {
        $manifest = base_path('node_modules/@orielphp/vue3/package.json');

        if (! File::exists($manifest)) {
            return 'unknown';
        }

        return File::json($manifest)['version'] ?? 'unknown';
    }
}
