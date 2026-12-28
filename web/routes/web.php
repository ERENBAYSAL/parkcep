<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\ParkingLotPageController;
use App\Http\Controllers\Web\TwoFactorController;
use App\Mail\MailSamples;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// Giris
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
});

// Iki asamali dogrulama: parolasi dogrulanmis, henuz oturum acmamis yonetici (kontrol controller icinde)
Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor');
Route::post('/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('two-factor.verify');
Route::get('/two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
Route::post('/two-factor/setup', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.setup.confirm');
Route::post('/two-factor/cancel', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');

// E-postadaki baglantilarin actigi sayfalar (islemleri sayfa icinden API yapar)
Route::view('/activate', 'auth.activate')->name('activate');
Route::view('/password/forgot', 'auth.forgot-password')->name('password.forgot');
Route::view('/password/reset', 'auth.reset-password')->name('password.reset');
Route::view('/email/verify', 'auth.verify-email')->name('email.verify');

// Oturum acmis kullanicilar
Route::middleware(['auth', 'web.active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::view('/notifications', 'notifications.index')->name('notifications.index');

    Route::middleware('web.role:platform_admin')->group(function () {
        Route::view('/platform/businesses', 'platform.businesses')->name('platform.businesses');
        Route::view('/platform/applications', 'platform.applications')->name('platform.applications');
    });

    Route::middleware('web.role:business_admin,staff')->group(function () {
        Route::view('/parking-lots', 'parking-lots.index')->name('parking-lots.index');
        Route::get('/parking-lots/{lot}', [ParkingLotPageController::class, 'show'])
            ->whereNumber('lot')
            ->name('parking-lots.show');

        Route::view('/reservations', 'reservations.index')->name('reservations.index');
        Route::view('/tariffs', 'tariffs.index')->name('tariffs.index');

        // Arac giris-cikis ve odeme: yalnizca ilgili izni olanlar
        Route::view('/gate', 'gate.index')
            ->middleware('web.can:vehicle_entry_exit,record_payment')
            ->name('gate.index');

        // Raporlar: hangi raporu kimin gorebilecegi API'de rapor bazinda denetlenir
        Route::view('/reports', 'reports.index')
            ->middleware('web.can:vehicle_entry_exit,view_revenue_reports')
            ->name('reports.index');
    });

    // Yalnizca isletme yoneticisi
    Route::middleware('web.role:business_admin')->group(function () {
        Route::view('/subscriptions', 'subscriptions.index')->name('subscriptions.index');
        Route::view('/campaigns', 'campaigns.index')->name('campaigns.index');
        Route::view('/blocked-plates', 'blocked-plates.index')->name('blocked-plates.index');
        Route::view('/closures', 'closures.index')->name('closures.index');
        Route::view('/staff', 'staff.index')->name('staff.index');
        Route::view('/audit-logs', 'audit.index')->name('audit.index');
    });
});

// Hesabim: parola ve iki asamali dogrulama (her rol)
Route::middleware(['auth', 'web.active'])->group(function () {
    Route::view('/account', 'account.index')->name('account.index');
});

// Musteri kaydi ve musteri sayfalari (musteriler de web'den kullanabilir)
Route::view('/register', 'auth.register')->middleware('guest')->name('register');

Route::middleware(['auth', 'web.active', 'web.role:customer'])->group(function () {
    Route::view('/my/vehicles', 'customer.vehicles')->name('customer.vehicles');
    Route::view('/my/subscriptions', 'customer.subscriptions')->name('customer.subscriptions');
    Route::view('/my/reservations', 'customer.reservations')->name('customer.reservations');
    Route::view('/my/reservations/new', 'customer.reservation-new')->name('customer.reservations.new');
    Route::view('/my/pickups', 'customer.pickups')->name('customer.pickups');
});

// Geri bildirim (platform disindaki tum roller) ve platform sayfalari
Route::middleware(['auth', 'web.active', 'web.role:business_admin,staff,customer'])->group(function () {
    Route::view('/feedback', 'feedback.index')->name('feedback.index');
});

Route::middleware(['auth', 'web.active', 'web.role:platform_admin'])->group(function () {
    Route::view('/platform/feedback', 'platform.feedback')->name('platform.feedback');
    Route::view('/platform/activity', 'platform.activity')->name('platform.activity');
});

// Yalnızca yerel geliştirmede: e-posta şablonlarını tarayıcıda önizleme.
if (app()->environment('local')) {
    Route::get('/dev/mail', function () {
        $links = collect(array_keys(MailSamples::all()))
            ->map(fn (string $name) => '<li><a href="/dev/mail/'.e($name).'">'.e($name).'</a></li>')
            ->implode('');

        return response('<h1 style="font-family:sans-serif">E-posta önizleme</h1><ul style="font-family:sans-serif;line-height:2">'.$links.'</ul>');
    });

    Route::get('/dev/mail/{name}', function (string $name) {
        $samples = MailSamples::all();

        abort_unless(isset($samples[$name]), 404);

        return response($samples[$name]->render());
    });
}

// Gizlilik ve KVKK aydinlatma metni (herkese acik)
Route::view('/privacy', 'legal.privacy')->name('legal.privacy');

// Platform: sistem günlüğü ekranı
Route::middleware(['auth', 'web.active', 'web.role:platform_admin'])->group(function () {
    Route::view('/platform/system-log', 'platform.system-log')->name('platform.system-log');
});
