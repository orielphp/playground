<?php

namespace App\Providers;

use App\Pages\LoginPage;
use App\Pages\OrielRenderHooksPage;
use App\Resources\Blog\PostResource;
use App\Resources\HR\Pages\ListExpenses;
use Carbon\CarbonImmutable;
use Closure;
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
use Oriel\Oriel\Navigation\NavigationGroup;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\TablesRenderHook;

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
        $this->configureRenderHooks();
        $this->configureStripHooks();
        $this->configureChromeHooks();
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

    /** One badge at each table control hook, on the render hooks page only, so no other table changes. */
    protected function configureRenderHooks(): void
    {
        // The first four cases are the regions, which the table regions page already shows.
        foreach (array_slice(TablesRenderHook::cases(), 4) as $hook) {
            OrielView::registerRenderHook($hook, fn (): array => [
                Badge::make($hook->slot())->color('info'),
                ...($hook === TablesRenderHook::ToolbarAfter ? [Action::make('Sync brands')->key('sync-brands')->color('gray')->action(fn () => null)] : []),
            ], OrielRenderHooksPage::class);
        }
    }

    /**
     * The sub navigation and tab hooks, a badge each, drawn only when the page is asked with `?hooks`,
     * so the Blog's and the expenses' own tests and shots keep their pages as they are.
     */
    protected function configureStripHooks(): void
    {
        $badge = fn (PanelsRenderHook $hook): Closure => fn (): ?Badge => request()->has('hooks') ? Badge::make($hook->value)->color('info') : null;

        foreach (PanelsRenderHook::cases() as $hook) {
            if (str_starts_with($hook->value, 'page.sub-navigation.')) {
                OrielView::registerRenderHook($hook, $badge($hook), PostResource::class);
            }

            if (str_contains($hook->value, '.tabs.')) {
                OrielView::registerRenderHook($hook, $badge($hook), ListExpenses::class);
            }
        }
    }

    /**
     * The shell's hook points, a badge at each on the render hooks page (the simple layout's two on the
     * login page), badges drawn only when asked with `?hooks`. The footer also
     * holds an action, which opens a modal and answers through the page's call route.
     */
    protected function configureChromeHooks(): void
    {
        foreach (PanelsRenderHook::CHROME as $hook) {
            $simple = str_starts_with($hook->value, 'simple-layout.');

            // The badge is asked for by the page's query; the action is not, because the call route
            // builds the page again without it and must find the action the page drew.
            // The user menu's profile points draw as menu items, so they take an action, never a badge.
            OrielView::registerRenderHook($hook, fn (): array => $hook->isMenuItems() ? [
                Action::make('Hook: '.$hook->value)->key(str_replace('.', '-', $hook->value))->color('gray')->action(fn () => Notification::make()->title($hook->value)->success()->send()),
            ] : [
                ...(request()->has('hooks') ? [Badge::make($hook->value)->color('info')] : []),
                ...($hook === PanelsRenderHook::Footer ? [
                    Action::make('Leave a note')->key('leave-note')->color('gray')
                        ->schema([TextInput::make('note')->required()])
                        ->action(fn (array $data) => Notification::make()->title('Noted: '.$data['note'])->success()->send()),
                ] : []),
            ], $simple ? LoginPage::class : OrielRenderHooksPage::class);
        }
    }

    /**
     * Application wide configuration (the ADR-0013 demo), narrowed to the users table so the showcase keeps v5's page
     * sizes; a per-table paginationPageOptions() still overrides it. The table's id is set before configureUsing() runs.
     */
    protected function configureOriel(): void
    {
        Oriel::navigationGroups([
            NavigationGroup::make('Shop')->icon('shopping-bag'),
            NavigationGroup::make('HR')->icon('users'),
            NavigationGroup::make('Projects')->icon('folder-kanban'),
            NavigationGroup::make('Blog')->icon('newspaper'),
            NavigationGroup::make('Components')->icon('puzzle')->extraSidebarAttributes(['data-nav-group' => 'components'])->extraTopbarAttributes(['data-nav-group' => 'components']),
        ]);

        Oriel::navigationItems([
            NavigationItem::make('Oriel documentation')->url('https://oriel.mintlify.site', true)->icon('book-open')->group('Components')->sort(1000),
            NavigationItem::make('Form demos')->url('/oriel-form#demos')->icon('file-text')->group('Components')->sort(1001)
                ->isActiveWhen(fn (): bool => request()->is('oriel-form', 'oriel-wizard')),
            NavigationItem::make('Plain form')->url('/oriel-form#plain')->group('Components')->parentItem('Form demos')->sort(1002)
                ->isActiveWhen(fn (): bool => request()->is('oriel-form')),
            NavigationItem::make('Wizard steps')->url('/oriel-wizard#steps')->group('Components')->parentItem('Form demos')->sort(1003)
                ->isActiveWhen(fn (): bool => request()->is('oriel-wizard')),
        ]);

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
