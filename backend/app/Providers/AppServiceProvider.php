<?php

namespace App\Providers;

use App\Mail\Transport\HttpRelayTransport;
use App\Models\PersonalAccessToken;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Límite de intentos contra fuerza bruta. Se cuenta por correo + IP para que varias
        // personas en la misma red (por ejemplo, en la expo) no se bloqueen entre sí.
        $porCorreo = fn (Request $request) => mb_strtolower((string) $request->input('email')).'|'.$request->ip();
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($porCorreo($request)));
        RateLimiter::for('auth-codes', fn (Request $request) => Limit::perMinute(5)->by($porCorreo($request)));
        // El código del reloj no lleva correo: se limita por IP.
        RateLimiter::for('watch-login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // MAIL_MAILER=relay: los correos se mandan al servicio mail-relay (Vercel),
        // que los envía por SMTP de Gmail. Render gratuito bloquea los puertos SMTP.
        Mail::extend('relay', fn (array $config) => new HttpRelayTransport(
            url: (string) ($config['endpoint'] ?? ''),
            secret: (string) ($config['secret'] ?? ''),
        ));
    }
}
