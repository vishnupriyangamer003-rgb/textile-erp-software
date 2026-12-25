<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Providers;

use App\Models\User;
use App\Support\Audit\AuditObserver;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\ImpersonationService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use App\Support\SuperAdmin\SuperAdminUiThemeResolver;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Default scope: no company (console, seeder, first run).
        // SetCurrentCompany overrides this with an instance for every web request.
        $this->app->bind(CurrentCompany::class, static fn () => CurrentCompany::none());

        // Phase 28 — one resolver per request. It keeps a per-request memory
        // cache on top of the 10-minute cache; if every consumer resolved its
        // own instance, a service could forget() its copy while the screen's
        // copy kept serving the pre-change values for the rest of the request.
        $this->app->singleton(SuperAdminControlResolver::class);

        // Phase 29 — same one-per-request reasoning as the control resolver:
        // the theme resolver is read several times per request (head styles,
        // density attribute, login page, dashboard) and must serve one
        // consistent snapshot that a Studio write can forget() in place.
        $this->app->singleton(SuperAdminUiThemeResolver::class);
        $this->app->singleton(SuperAdminStudioResolver::class);

        $this->registerCrudSwitchGate();
    }

    /**
     * Phase 23 — display/report-only mode: while the ACTIVE company has
     * `allow_crud = false`, every mutation ability is denied. That is what
     * makes Create/Edit/Delete buttons and mutation forms disappear from the
     * HTML app-wide (`@can` blocks and the sidebar both consult the Gate),
     * instead of relying on each view remembering to check a flag.
     *
     * Registered in register(), NOT boot(): Spatie attaches its own
     * Gate::before the first time the Gate resolves (during boot) and answers
     * `true` for any permission the user already holds, which would
     * short-circuit this check. Registering here puts this callback first;
     * returning null leaves every other check — Spatie's permission lookup and
     * the Super-Admin bypass — exactly as it was.
     */
    private function registerCrudSwitchGate(): void
    {
        Gate::before(static function (User $user, string $ability): ?bool {
            if ($user->hasRole('super-admin')) {
                return null;
            }

            if (! self::isMutationAbility($ability) || crudEnabled()) {
                return null;
            }

            return false;
        });
    }

    /** Abilities that create/change/remove data (reads and exports are not). */
    private static function isMutationAbility(string $ability): bool
    {
        foreach (['.create', '.update', '.delete', '.adjust', '.approve'] as $suffix) {
            if (str_ends_with($ability, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Single override point: super-admin passes every permission check.
        // Returning null lets the normal permission checks continue for everyone else.
        Gate::before(
            static fn (User $user, string $ability) => $user->hasRole('super-admin') ? true : null,
        );

        $this->registerAuditTrail();
        $this->registerImpersonationLifecycle();
        $this->registerMigrateSeeding();
        $this->registerRateLimiters();
        $this->guardStaleViteHotFile();
    }

    /**
     * Phase 27.3 — a "Login As" visit auto-ends on sign-out.
     *
     * Closing the row from the Logout event (rather than only from the leave
     * button) means every path out of a session — the menu, the session
     * settings screen, the Phase 26 session window — stamps `ended_at` and
     * writes the closing `impersonation.ended` audit instead of leaving a
     * visit that looks live forever. Reads the session, not the event user:
     * while impersonating the event user is the TARGET, and it is the real
     * Super-Admin's row that must be closed.
     */
    private function registerImpersonationLifecycle(): void
    {
        Event::listen(Logout::class, static function (): void {
            $request = request();

            if (! $request->hasSession()) {
                return;
            }

            app(ImpersonationService::class)->closeOnLogout($request);
        });
    }

    private function guardStaleViteHotFile(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $hot = public_path('hot');

        if (! is_file($hot)) {
            return;
        }

        $parts = parse_url(trim((string) @file_get_contents($hot)));
        $host = $parts['host'] ?? null;
        $port = $parts['port'] ?? null;

        if (! is_string($host) || ! is_int($port)) {
            @unlink($hot);

            return;
        }

        $socket = @fsockopen($host, $port, $errno, $errstr, 0.05);

        if ($socket === false) {
            @unlink($hot);

            return;
        }

        fclose($socket);
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('uploads', static fn (Request $request) => Limit::perMinute(30)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));

        RateLimiter::for('exports', static fn (Request $request) => Limit::perMinute(20)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));
    }

    /**
     * Local development convenience: `php artisan migrate` finishes with
     * understandable data instead of empty tables.
     *
     * A migration only creates structure — once a migration command exits
     * successfully we seed the demo rows so the schema can be read off the
     * screens (owner request: "while running the migration, make the data
     * understandable"):
     *
     *  - empty database  → the full `DatabaseSeeder` (roles, unit catalogue,
     *    company tree, masters, demo logins, then `DemoDataSeeder`),
     *  - database with data → `DemoDataSeeder` only, which is idempotent and
     *    fills any *new* tables this migration just added.
     *
     * `migrate:fresh`/`migrate:refresh` are included because their nested
     * `migrate` call never dispatches its own command event — only the
     * top-level command does. `migrate:rollback` is deliberately excluded:
     * dropping tables must not re-seed them.
     *
     * Never runs during tests (`runningUnitTests()` — `RefreshDatabase`
     * migrates before every test) and never outside the local environment, so
     * production and CI databases are untouched.
     */
    private function registerMigrateSeeding(): void
    {
        Event::listen(CommandFinished::class, static function (CommandFinished $event): void {
            if (! in_array($event->command, ['migrate', 'migrate:fresh', 'migrate:refresh'], true)
                || $event->exitCode !== 0
            ) {
                return;
            }

            if (app()->runningUnitTests() || ! app()->isLocal()) {
                return;
            }

            $isEmpty = ! Schema::hasTable('companies') || ! Schema::hasTable('units')
                || ! DB::table('companies')->exists()
                || ! DB::table('units')->exists();

            Artisan::call('db:seed', $isEmpty
                ? ['--force' => true]
                : ['--class' => DemoDataSeeder::class, '--force' => true]);

            $output = rtrim(Artisan::output());
            if ($output !== '') {
                $event->output->writeln($output);
            }
        });
    }

    /**
     * Audit trail: attach the observer to every configured model and register
     * the short morph aliases used by audit_logs.auditable_type.
     */
    private function registerAuditTrail(): void
    {
        $morphMap = array_filter(
            (array) config('audit.morph_map', []),
            static fn (string $class): bool => class_exists($class),
        );

        if ($morphMap !== []) {
            Relation::morphMap($morphMap, false);
        }

        foreach ((array) config('audit.auditable', []) as $class) {
            if (class_exists($class)) {
                $class::observe(AuditObserver::class);
            }
        }
    }
}
