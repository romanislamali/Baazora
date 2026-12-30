<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use App\Tenancy\Passwords\TenantPasswordBrokerManager;
use App\Tenancy\QueueTenancy;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->extend('auth.password', fn ($manager, Application $app) => new TenantPasswordBrokerManager($app));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        QueueTenancy::register();

        Password::defaults(fn () => Password::min(10));

        $this->configureGates();
        $this->configureLivewire();
        $this->configureRateLimits();
    }

    private function configureGates(): void
    {
        Gate::define('access-admin', fn (User $user) => $user->canAccessAdmin());
        Gate::define('manage-staff', fn (User $user) => $user->role === UserRole::Owner);

        foreach (Permission::cases() as $permission) {
            Gate::define("manage-{$permission->value}", fn (User $user) => $user->hasPermission($permission));
        }
    }

    private function configureLivewire(): void
    {
        // Livewire's own update route does not know about tenants.
        Livewire::setUpdateRoute(fn ($handle, string $path) => Route::post($path, $handle)
            ->middleware(['tenant', 'web'])
            ->name('tenant.livewire.update'));

        // Also log out open admin screens when the password changes.
        Livewire::addPersistentMiddleware(AuthenticateSession::class);
    }

    private function configureRateLimits(): void
    {
        RateLimiter::for('storefront', function (Request $request): array {
            $tenant = app(TenantContext::class)->id();

            // Admin screens send many small Livewire requests.
            if ($request->user()?->canAccessAdmin()) {
                return [Limit::perMinute(config('tenancy.rate_limits.per_staff'))->by("staff:{$request->user()->id}")];
            }

            return [
                Limit::perMinute(config('tenancy.rate_limits.per_ip'))->by("ip:{$tenant}:{$request->ip()}"),
                Limit::perMinute(config('tenancy.rate_limits.per_tenant'))->by("tenant:{$tenant}"),
            ];
        });

        // For login, registration, password reset and payment routes.
        RateLimiter::for('sensitive', function (Request $request): array {
            $tenant = app(TenantContext::class)->id();
            $email = User::normalizeEmail($request->string('email')->toString());

            return [
                Limit::perMinute(config('tenancy.rate_limits.sensitive'))->by("{$tenant}:{$request->ip()}:{$email}"),
                Limit::perMinute(config('tenancy.rate_limits.sensitive_per_ip'))->by("{$tenant}:{$request->ip()}"),
            ];
        });
    }
}
