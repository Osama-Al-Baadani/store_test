<?php

namespace App\Providers;

use Filament\Support\Facades\FilamentTimezone;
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
        // app.timezone stays UTC — that's how every created_at/updated_at is
        // actually stored, and changing it would reinterpret existing UTC
        // rows as already-local on every future read. This only affects how
        // Filament *displays* dateTime()/date()/time() columns and entries
        // (every ->dateTime('d/m/Y H:i') across the admin resources) — the
        // business is in Riyadh, so the panel should read in Riyadh time
        // without every admin mentally adding 3 hours to what's on screen.
        FilamentTimezone::set('Asia/Riyadh');
    }
}
