<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureOpenSite();
    }

    /**
     * Decision D1: sign in, the session and the password broker ask a provider that leaves out the
     * demo people the open demos write, so no edit of theirs makes one an account, and the open
     * writes are throttled.
     */
    protected function configureOpenSite(): void
    {
        Auth::provider('accounts', fn (Application $app, array $config): EloquentUserProvider => (new EloquentUserProvider($app->make('hash'), Arr::string($config, 'model')))
            ->withQuery(fn (Builder $query) => $query->where('demo', false)));

        // Every write the open site answers, guest or signed in, is bounded per address; a read is not.
        RateLimiter::for('writes', fn (Request $request): Limit => $request->isMethodSafe() ? Limit::none() : Limit::perMinute(60)->by((string) $request->ip()));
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
