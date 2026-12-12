<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('components.pagination');

        // NFR-16: chat flood protection, per user.
        RateLimiter::for('chat', function (Request $request) {
            return Limit::perMinute(config('moodie.chat.messages_per_minute'))
                ->by('chat:'.($request->user()?->id ?: $request->ip()));
        });

        Gate::define('admin', fn ($user) => $user->isAdmin());

        // Data every page layout needs.
        View::composer('components.layouts.app', function ($view) {
            $user = auth()->user();

            $view->with([
                'siteName' => setting('site_name'),
                'siteLogo' => setting('site_logo') ? asset('storage/'.setting('site_logo')) : null,
                'unreadNotifications' => $user ? $user->unreadNotifications()->count() : 0,
            ]);
        });

        View::composer('components.layouts.guest', function ($view) {
            $view->with([
                'siteName' => setting('site_name'),
                'siteLogo' => setting('site_logo') ? asset('storage/'.setting('site_logo')) : null,
            ]);
        });
    }
}
