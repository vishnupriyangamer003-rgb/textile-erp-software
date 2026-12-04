<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Audit\AuditObserver;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Single override point: super-admin passes every permission check.
        // Returning null lets the normal permission checks continue for everyone else.
        Gate::before(
            static fn (User $user, string $ability) => $user->hasRole('super-admin') ? true : null,
        );

        $this->registerAuditTrail();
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
