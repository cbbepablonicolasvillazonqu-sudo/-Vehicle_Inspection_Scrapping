<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        // Una sola regla de contraseña para el alta, la edición, el perfil y
        // el restablecimiento: 12 caracteres con letras y números.
        Password::defaults(fn () => Password::min(12)->letters()->numbers());

        // Fechas en español para toda la aplicación (ej. "julio 2026").
        Carbon::setLocale('es');
        Date::setLocale('es');
    }
}
