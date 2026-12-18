<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\DocumentNumber::class);
        $this->app->bind(\App\Services\Messaging\WhatsAppDriver::class, function () {
            $c = config('avos.whatsapp');

            return $c['driver'] === 'cloud_api' && $c['token'] && $c['phone_number_id']
                ? new \App\Services\Messaging\CloudApiWhatsAppDriver($c['token'], $c['phone_number_id'], $c['api_version'], $c['language'])
                : new \App\Services\Messaging\LogWhatsAppDriver;
        });
    }

    public function boot(): void
    {
        // Every permission in config/avos.php becomes a gate: @can('x') in views,
        // ->middleware('can:x') on routes. Checked server-side on every request.
        foreach (array_keys(config('avos.permissions')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->canDo($permission));
        }

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('password-email', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        Paginator::defaultView('partials.pagination');
    }
}
