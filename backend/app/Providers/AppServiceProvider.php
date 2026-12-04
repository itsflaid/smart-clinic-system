<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        // Rate limit booking dihitung per user, bukan per IP: pasien di balik
        // NAT yang sama tidak saling menghabiskan kuota (RULES.md §5).
        RateLimiter::for('booking', fn (Request $request): Limit => Limit::perMinute(30)
            ->by($request->user()?->id ?? $request->ip()));

        RateLimiter::for('login', fn (Request $request): array => [
            // Per akun + IP: 5 percobaan/menit (perilaku lama, tapi tidak saling blokir antar-akun).
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            // Batas kasar per IP supaya rotasi email tidak jadi celah brute force.
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }
}
