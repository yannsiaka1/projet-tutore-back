<?php

namespace App\Providers;

use App\Database\RetryingPostgresConnector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.pgsql', RetryingPostgresConnector::class);

        // L'inscription attend la réponse de Brevo : mieux vaut échouer vite que bloquer la page.
        $this->app->bind(HttpClientInterface::class, fn () => HttpClient::create(['timeout' => 10, 'max_duration' => 15]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Envoi par HTTPS : l'hébergeur bloque le SMTP.
        Mail::extend('brevo', fn () => new BrevoApiTransport(
            (string) config('services.brevo.key'),
            $this->app->make(HttpClientInterface::class),
        ));

        // Par compte et non par adresse IP : derrière le proxy de l'hébergeur, l'IP est partagée.
        RateLimiter::for('connexion', fn (Request $request) => Limit::perMinute(10)
            ->by(strtolower((string) $request->input('email')))
            ->response(fn () => response()->json(['message' => 'Trop de tentatives, réessayez dans une minute.'], 429)));
    }
}
