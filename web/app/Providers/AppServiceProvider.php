<?php

namespace App\Providers;

use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Tariff;
use App\Observers\ParkingSessionObserver;
use App\Observers\PaymentObserver;
use App\Observers\ReservationObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers());

        // Tarife surumleri onbellekte tutulur (TariffService); yeni surum eklenince ilgili otoparkin onbellegi silinir.
        Tariff::created(fn (Tariff $tariff) => Cache::forget('tariffs:lot:'.$tariff->parking_lot_id));

        // Bildirimler servis katmanindan bagimsiz, model olaylarina baglidir.
        Reservation::observe(ReservationObserver::class);
        ParkingSession::observe(ParkingSessionObserver::class);
        Payment::observe(PaymentObserver::class);

        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('mfa', function (Request $request) {
            return Limit::perMinute(5)->by('mfa|'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('register', function (Request $request) {
            return [
                Limit::perMinute(5)->by('register|'.$request->ip()),
                Limit::perHour(20)->by('register-hour|'.$request->ip()),
            ];
        });

        RateLimiter::for('recovery', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('recovery|'.$email.'|'.$request->ip()),
                Limit::perMinute(20)->by('recovery-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('resend', function (Request $request) {
            return Limit::perMinute(3)->by('resend|'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });
    }
}
