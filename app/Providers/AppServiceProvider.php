<?php

namespace App\Providers;

use App\Database\RetryingPostgresConnector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.pgsql', RetryingPostgresConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Par compte et non par adresse IP : derrière le proxy de l'hébergeur, l'IP est partagée.
        RateLimiter::for('connexion', fn (Request $request) => Limit::perMinute(10)
            ->by(strtolower((string) $request->input('email')))
            ->response(fn () => response()->json(['message' => 'Trop de tentatives, réessayez dans une minute.'], 429)));
    }
}
