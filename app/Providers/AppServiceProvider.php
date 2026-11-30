<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Oriel\Oriel\Schema\Components\Table;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureOriel();
    }

    /**
     * Application wide configuration (the ADR-0013 demo), narrowed to the users table so the showcase keeps v5's page
     * sizes; a per-table paginationPageOptions() still overrides it. The table's id is set before configureUsing() runs.
     */
    protected function configureOriel(): void
    {
        Table::configureUsing(function (Table $table): void {
            if ($table->deferredLoadingKey() === 'users') {
                $table->paginationPageOptions([10, 25, 100]);
            }
        });
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
