<?php

namespace App\Http\Controllers;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

class OrielCheckController extends Controller
{
    public function __invoke(): Response
    {
        $coreVersion = InstalledVersions::getPrettyVersion('oriel/oriel');
        $rendererVersion = $this->rendererVersion();

        $envelope = Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Card::make()
                        ->header([
                            Heading::make('Oriel link check')->level(1),
                        ])
                        ->schema([
                            Text::make("Core (oriel/oriel): {$coreVersion}")->key('core-version'),
                            Text::make("Renderer (@oriel/vue3): {$rendererVersion}")->key('renderer-version'),
                            Badge::make('Rendered by @oriel/vue3'),
                            Badge::make('Danger')->color('danger'),
                            Badge::make('Gray')->color('gray'),
                        ]),
                ]),
        );

        return Inertia::render('OrielCheck', [
            'envelope' => $envelope,
        ]);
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
