<?php

namespace App\Pages;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Badge;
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
