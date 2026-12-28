<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountSecurityController;
use App\Http\Controllers\Api\V1\ActivationController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlockedPlateController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\CapacityController;
use App\Http\Controllers\Api\V1\Customer\AuthorizedPickupController;
use App\Http\Controllers\Api\V1\Customer\LotController as CustomerLotController;
use App\Http\Controllers\Api\V1\Customer\ReservationController as CustomerReservationController;
use App\Http\Controllers\Api\V1\Customer\ReservationExtensionController as CustomerReservationExtensionController;
use App\Http\Controllers\Api\V1\Customer\SubscriptionController as CustomerSubscriptionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\FeedbackController;
use App\Http\Controllers\Api\V1\HandoverSettingsController;
use App\Http\Controllers\Api\V1\MfaController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\ParkingLotClosureController;
use App\Http\Controllers\Api\V1\ParkingLotController;
use App\Http\Controllers\Api\V1\ParkingLotPlanController;
use App\Http\Controllers\Api\V1\ParkingLotReservationController;
use App\Http\Controllers\Api\V1\ParkingLotReservationExtensionController;
use App\Http\Controllers\Api\V1\ParkingLotWorkingHoursController;
use App\Http\Controllers\Api\V1\ParkingSessionController;
use App\Http\Controllers\Api\V1\ParkingSpotController;
use App\Http\Controllers\Api\V1\ParkingSpotImportController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\Platform\BusinessAdminController;
use App\Http\Controllers\Api\V1\Platform\BusinessApplicationController;
use App\Http\Controllers\Api\V1\Platform\BusinessController as PlatformBusinessController;
use App\Http\Controllers\Api\V1\Platform\OverviewController;
use App\Http\Controllers\Api\V1\Platform\SystemLogController;
use App\Http\Controllers\Api\V1\QrVerificationController;
use App\Http\Controllers\Api\V1\RegisterBusinessController;
use App\Http\Controllers\Api\V1\RegisterController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SessionAuthorizedPickupController;
use App\Http\Controllers\Api\V1\SessionCorrectionController;
use App\Http\Controllers\Api\V1\SessionReceiptController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\SubscriptionRefundController;
use App\Http\Controllers\Api\V1\SubscriptionSettingsController;
use App\Http\Controllers\Api\V1\TariffController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\WalkInSettingsController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureFullAccess;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\RequireVerifiedEmail;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/register', RegisterController::class)->middleware('throttle:register');
    Route::post('auth/register-business', RegisterBusinessController::class)->middleware('throttle:register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('auth/activate', ActivationController::class)->middleware('throttle:10,1');

    Route::post('auth/email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:recovery');
    Route::post('auth/password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:recovery');
    Route::post('auth/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:recovery');

    // Iki asamali dogrulama: yalnizca girisin ardindan verilen kisa omurlu "mfa-challenge" token'lariyla
    Route::prefix('auth/mfa')
        ->middleware(['auth:sanctum', EnsureAccountIsActive::class, 'throttle:mfa'])
        ->group(function () {
            Route::post('setup', [MfaController::class, 'setup']);
            Route::post('confirm', [MfaController::class, 'confirm']);
            Route::post('verify', [MfaController::class, 'verify']);
        });

    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, EnsureFullAccess::class])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:resend');

        // Bildirim merkezi: her kullanici yalnizca kendi bildirimlerini gorur
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->whereNumber('notification');

        // Platform yoneticisi: yalnizca isletme hesaplari
        Route::prefix('platform')->middleware(RequireRole::class.':platform_admin')->group(function () {
            Route::get('businesses', [PlatformBusinessController::class, 'index']);
            Route::post('businesses', [PlatformBusinessController::class, 'store']);
            Route::patch('businesses/{business}/status', [PlatformBusinessController::class, 'updateStatus'])
                ->whereNumber('business');
        });

        // Musteri: araclar, otopark katalogu, kendi rezervasyonlari ve abonelikleri
        Route::middleware(RequireRole::class.':customer')->group(function () {
            Route::get('vehicles', [VehicleController::class, 'index']);
            Route::post('vehicles', [VehicleController::class, 'store']);
            Route::patch('vehicles/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle');
            Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle');

            Route::get('lots', [CustomerLotController::class, 'index']);
            Route::get('lots/{parkingLot}/availability', [CustomerLotController::class, 'availability'])
                ->whereNumber('parkingLot');

            Route::get('subscriptions', [CustomerSubscriptionController::class, 'index']);
            Route::get('subscriptions/{subscription}', [CustomerSubscriptionController::class, 'show'])
                ->whereNumber('subscription');

            Route::get('reservations', [CustomerReservationController::class, 'index']);
            Route::post('reservations/holds', [CustomerReservationController::class, 'hold'])
                ->middleware([RequireVerifiedEmail::class, 'throttle:30,1']);
            Route::get('reservations/{reservation}', [CustomerReservationController::class, 'show'])
                ->whereNumber('reservation');
            Route::post('reservations/{reservation}/confirm', [CustomerReservationController::class, 'confirm'])
                ->whereNumber('reservation')
                ->middleware([RequireVerifiedEmail::class, 'throttle:30,1']);
            Route::post('reservations/{reservation}/extend', CustomerReservationExtensionController::class)
                ->whereNumber('reservation')
                ->middleware([RequireVerifiedEmail::class, 'throttle:30,1']);
            Route::post('reservations/{reservation}/cancel', [CustomerReservationController::class, 'cancel'])
                ->whereNumber('reservation');
        });

        // Isletme yoneticisi ve personel. Yazma islemlerinde izin kontrolu controller'da yapilir.
        Route::middleware(RequireRole::class.':business_admin,staff')->group(function () {
            // Raporlar: hangi raporu kimin gorebilecegi ReportController icinde (rapor bazinda) denetlenir
            Route::get('reports', [ReportController::class, 'index']);
            Route::get('reports/{report}', [ReportController::class, 'show'])
                ->where('report', '[a-z-]+')
                ->middleware('throttle:120,1');
            Route::get('reports/{report}/export', [ReportController::class, 'export'])
                ->where('report', '[a-z-]+')
                ->middleware('throttle:30,1');

            Route::get('parking-lots', [ParkingLotController::class, 'index']);
            Route::get('parking-lots/{parkingLot}', [ParkingLotController::class, 'show'])
                ->whereNumber('parkingLot');

            Route::get('parking-lots/{parkingLot}/reservations', [ParkingLotReservationController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/reservations/{reservation}/extend', ParkingLotReservationExtensionController::class)
                ->whereNumber(['parkingLot', 'reservation'])
                ->middleware('throttle:60,1');

            // Tarifeler: goruntuleme ve ucret onizleme
            Route::get('parking-lots/{parkingLot}/tariffs', [TariffController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::get('parking-lots/{parkingLot}/tariffs/current', [TariffController::class, 'current'])
                ->whereNumber('parkingLot');
            Route::get('parking-lots/{parkingLot}/fee-preview', [TariffController::class, 'preview'])
                ->whereNumber('parkingLot');

            // Giris kapisi: QR dogrulama, plaka ile arama ve plakanin aktif aboneligi
            Route::post('parking-lots/{parkingLot}/qr/verify', [QrVerificationController::class, 'verify'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:120,1');
            Route::get('parking-lots/{parkingLot}/reservations/lookup', [QrVerificationController::class, 'lookup'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:120,1');
            Route::get('parking-lots/{parkingLot}/subscriptions/lookup', [SubscriptionController::class, 'lookup'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:120,1');

            Route::get('parking-lots/{parkingLot}/blocked-plates/lookup', [BlockedPlateController::class, 'lookup'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:120,1');

            // Arac giris-cikis
            Route::get('parking-lots/{parkingLot}/walk-in/spots', [ParkingSessionController::class, 'walkInSpots'])
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/entries', [ParkingSessionController::class, 'enter'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:120,1');
            Route::get('parking-lots/{parkingLot}/sessions', [ParkingSessionController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::get('parking-lots/{parkingLot}/sessions/{session}', [ParkingSessionController::class, 'show'])
                ->whereNumber(['parkingLot', 'session']);
            Route::post('parking-lots/{parkingLot}/sessions/{session}/checkout', [ParkingSessionController::class, 'checkout'])
                ->whereNumber(['parkingLot', 'session']);
            Route::post('parking-lots/{parkingLot}/sessions/{session}/exit', [ParkingSessionController::class, 'leave'])
                ->whereNumber(['parkingLot', 'session']);

            // Odeme kayitlari
            Route::get('parking-lots/{parkingLot}/sessions/{session}/payments', [PaymentController::class, 'index'])
                ->whereNumber(['parkingLot', 'session']);
            Route::post('parking-lots/{parkingLot}/sessions/{session}/payments', [PaymentController::class, 'store'])
                ->whereNumber(['parkingLot', 'session']);
            Route::patch('parking-lots/{parkingLot}/payments/{payment}', [PaymentController::class, 'update'])
                ->whereNumber(['parkingLot', 'payment']);
            Route::post('parking-lots/{parkingLot}/payments/{payment}/mark-paid', [PaymentController::class, 'markPaid'])
                ->whereNumber(['parkingLot', 'payment']);
            Route::post('parking-lots/{parkingLot}/payments/{payment}/cancel', [PaymentController::class, 'cancel'])
                ->whereNumber(['parkingLot', 'payment']);

            Route::get('parking-lots/{parkingLot}/spots', [ParkingSpotController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::get('parking-lots/{parkingLot}/capacity', CapacityController::class)
                ->whereNumber('parkingLot');
            Route::get('parking-lots/{parkingLot}/plan', ParkingLotPlanController::class)
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/spots', [ParkingSpotController::class, 'store'])
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/spots/bulk', [ParkingSpotController::class, 'bulk'])
                ->whereNumber('parkingLot');
            Route::patch('parking-lots/{parkingLot}/spots/{spot}', [ParkingSpotController::class, 'update'])
                ->whereNumber(['parkingLot', 'spot']);
            Route::delete('parking-lots/{parkingLot}/spots/{spot}', [ParkingSpotController::class, 'destroy'])
                ->whereNumber(['parkingLot', 'spot']);
        });

        // Yalnizca isletme yoneticisi: otopark, kurallar, kapanislar, tarifeler, abonelikler ve personel yonetimi
        Route::middleware(RequireRole::class.':business_admin')->group(function () {
            Route::post('parking-lots', [ParkingLotController::class, 'store']);
            Route::patch('parking-lots/{parkingLot}', [ParkingLotController::class, 'update'])
                ->whereNumber('parkingLot');
            Route::patch('parking-lots/{parkingLot}/reservation-settings', [ParkingLotReservationController::class, 'updateSettings'])
                ->whereNumber('parkingLot');
            Route::patch('parking-lots/{parkingLot}/walk-in-settings', WalkInSettingsController::class)
                ->whereNumber('parkingLot');
            Route::patch('parking-lots/{parkingLot}/subscription-settings', SubscriptionSettingsController::class)
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/reservations/{reservation}/cancel', [ParkingLotReservationController::class, 'cancel'])
                ->whereNumber(['parkingLot', 'reservation']);

            Route::post('parking-lots/{parkingLot}/tariffs', [TariffController::class, 'store'])
                ->whereNumber('parkingLot');

            Route::get('parking-lots/{parkingLot}/subscriptions', [SubscriptionController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/subscriptions', [SubscriptionController::class, 'store'])
                ->whereNumber('parkingLot')
                ->middleware('throttle:60,1');
            Route::post('parking-lots/{parkingLot}/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])
                ->whereNumber(['parkingLot', 'subscription']);

            Route::get('parking-lots/{parkingLot}/closures', [ParkingLotClosureController::class, 'index'])
                ->whereNumber('parkingLot');
            Route::post('parking-lots/{parkingLot}/closures', [ParkingLotClosureController::class, 'store'])
                ->whereNumber('parkingLot');
            Route::delete('parking-lots/{parkingLot}/closures/{closure}', [ParkingLotClosureController::class, 'destroy'])
                ->whereNumber(['parkingLot', 'closure']);

            Route::get('campaigns', [CampaignController::class, 'index']);
            Route::post('campaigns', [CampaignController::class, 'store']);
            Route::put('campaigns/{campaign}', [CampaignController::class, 'update'])->whereNumber('campaign');
            Route::patch('campaigns/{campaign}/status', [CampaignController::class, 'updateStatus'])
                ->whereNumber('campaign');
            Route::delete('campaigns/{campaign}', [CampaignController::class, 'destroy'])->whereNumber('campaign');

            Route::get('blocked-plates', [BlockedPlateController::class, 'index']);
            Route::post('blocked-plates', [BlockedPlateController::class, 'store'])->middleware('throttle:60,1');
            Route::delete('blocked-plates/{blockedPlate}', [BlockedPlateController::class, 'destroy'])
                ->whereNumber('blockedPlate');

            Route::get('staff', [StaffController::class, 'index']);
            Route::post('staff', [StaffController::class, 'store']);
            Route::patch('staff/{staff}', [StaffController::class, 'update'])->whereNumber('staff');
            Route::post('staff/{staff}/activation', [StaffController::class, 'resendActivation'])
                ->whereNumber('staff');
        });
    });
});

// ---- Hesap guvenligi ve platform yoneticisinin isletme yoneticisi hesap islemleri ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
    ])->group(function () {
        Route::post('auth/password/change', [AccountSecurityController::class, 'changePassword'])
            ->middleware('throttle:10,1');
        Route::post('auth/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerateRecoveryCodes'])
            ->middleware('throttle:mfa');

        Route::prefix('platform')
            ->middleware([RequireRole::class.':platform_admin', 'throttle:60,1'])
            ->group(function () {
                Route::get('businesses/{business}/admins', [BusinessAdminController::class, 'index'])
                    ->whereNumber('business');
                Route::post('businesses/{business}/admins/{admin}/reset-two-factor', [BusinessAdminController::class, 'resetTwoFactor'])
                    ->whereNumber(['business', 'admin']);
                Route::post('businesses/{business}/admins/{admin}/activation', [BusinessAdminController::class, 'reissueActivation'])
                    ->whereNumber(['business', 'admin']);
            });
    });
});

// ---- Otopark calisma saatleri (yalnizca isletme yoneticisi) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin',
    ])->group(function () {
        Route::patch('parking-lots/{parkingLot}/working-hours', ParkingLotWorkingHoursController::class)
            ->whereNumber('parkingLot');
    });
});

// ---- Tamamlanmis islem duzeltmeleri (gorme: yonetici + giris-cikis/odeme izinli personel; ekleme: yalnizca yonetici) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff',
    ])->group(function () {
        Route::get('parking-lots/{parkingLot}/sessions/{session}/corrections', [SessionCorrectionController::class, 'index'])
            ->whereNumber(['parkingLot', 'session']);
        Route::post('parking-lots/{parkingLot}/sessions/{session}/corrections', [SessionCorrectionController::class, 'store'])
            ->whereNumber(['parkingLot', 'session'])
            ->middleware('throttle:60,1');
        Route::get('parking-lots/{parkingLot}/corrections/summary', [SessionCorrectionController::class, 'summary'])
            ->whereNumber('parkingLot');
    });
});

// ---- Abonelik iade kurali ve iade kayitlari (yalnizca isletme yoneticisi) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin',
    ])->group(function () {
        Route::patch('parking-lots/{parkingLot}/refund-settings', [SubscriptionRefundController::class, 'settings'])
            ->whereNumber('parkingLot');
        Route::get('parking-lots/{parkingLot}/refunds', [SubscriptionRefundController::class, 'index'])
            ->whereNumber('parkingLot');
        Route::get('parking-lots/{parkingLot}/subscriptions/{subscription}/refund-preview', [SubscriptionRefundController::class, 'preview'])
            ->whereNumber(['parkingLot', 'subscription']);
        Route::post('parking-lots/{parkingLot}/refunds/{refund}/complete', [SubscriptionRefundController::class, 'complete'])
            ->whereNumber(['parkingLot', 'refund']);
    });
});

// ---- Denetim kayitlari (yalnizca isletme yoneticisi, salt okunur) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin',
    ])->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('audit-logs/filters', [AuditLogController::class, 'filters']);
    });
});

// ---- Fis (yonetici + giris-cikis/odeme izinli personel) ve teslim guvenligi ayari (yonetici) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff',
    ])->group(function () {
        Route::get('parking-lots/{parkingLot}/sessions/{session}/receipt', [SessionReceiptController::class, 'show'])
            ->whereNumber(['parkingLot', 'session']);
    });

    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin',
    ])->group(function () {
        Route::patch('parking-lots/{parkingLot}/handover-settings', [HandoverSettingsController::class, 'update'])
            ->whereNumber('parkingLot');
    });
});

// ---- Arac teslim yetkilileri: musteri yonetir; personel cikista gorur ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':customer',
    ])->group(function () {
        Route::get('authorized-pickups', [AuthorizedPickupController::class, 'index']);
        Route::post('authorized-pickups', [AuthorizedPickupController::class, 'store']);
        Route::delete('authorized-pickups/{pickup}', [AuthorizedPickupController::class, 'destroy'])
            ->whereNumber('pickup');
    });

    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff',
    ])->group(function () {
        Route::get('parking-lots/{parkingLot}/sessions/{session}/authorized-pickups', [SessionAuthorizedPickupController::class, 'index'])
            ->whereNumber(['parkingLot', 'session']);
    });
});

// ---- Geri bildirim (isletme yoneticisi, personel, musteri) ve platform ozeti/gelen kutusu ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff,customer',
    ])->group(function () {
        Route::get('feedback', [FeedbackController::class, 'index']);
        Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:10,60');
        Route::get('feedback/{ticket}', [FeedbackController::class, 'show'])->whereNumber('ticket');
        Route::post('feedback/{ticket}/messages', [FeedbackController::class, 'reply'])
            ->whereNumber('ticket')
            ->middleware('throttle:30,1');
    });

    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':platform_admin',
    ])->prefix('platform')->group(function () {
        Route::get('overview', [OverviewController::class, 'overview']);
        Route::get('businesses/{business}/summary', [OverviewController::class, 'businessSummary'])
            ->whereNumber('business');
        Route::get('applications', [BusinessApplicationController::class, 'index']);
        Route::patch('businesses/{business}/phone-verification', [BusinessApplicationController::class, 'verifyPhone'])
            ->whereNumber('business');
        Route::get('activity', [OverviewController::class, 'activity']);

        Route::get('feedback/summary', [App\Http\Controllers\Api\V1\Platform\FeedbackController::class, 'summary']);
        Route::get('feedback', [App\Http\Controllers\Api\V1\Platform\FeedbackController::class, 'index']);
        Route::get('feedback/{ticket}', [App\Http\Controllers\Api\V1\Platform\FeedbackController::class, 'show'])->whereNumber('ticket');
        Route::patch('feedback/{ticket}', [App\Http\Controllers\Api\V1\Platform\FeedbackController::class, 'update'])->whereNumber('ticket');
        Route::post('feedback/{ticket}/messages', [App\Http\Controllers\Api\V1\Platform\FeedbackController::class, 'reply'])->whereNumber('ticket');
    });
});

// ---- Hesabım: profil, açık oturumlar, hesap silme (müşteri) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
    ])->prefix('account')->group(function () {
        Route::patch('profile', [AccountController::class, 'profile'])->middleware('throttle:10,1');
        Route::get('sessions', [AccountController::class, 'sessions']);
        Route::post('sessions/revoke-others', [AccountController::class, 'revokeOtherSessions'])->middleware('throttle:10,1');
        Route::delete('sessions/{key}', [AccountController::class, 'revokeSession'])
            ->where('key', '[A-Za-z0-9_-]+')
            ->middleware('throttle:20,1');
    });

    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':customer',
    ])->group(function () {
        Route::post('account/delete', [AccountController::class, 'destroy'])->middleware('throttle:5,1');
    });
});

// ---- Bildirim tercihleri (tüm roller; platform yöneticisinin kategorisi yoktur) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
    ])->group(function () {
        Route::get('notification-preferences', [NotificationPreferenceController::class, 'index']);
        Route::put('notification-preferences', [NotificationPreferenceController::class, 'update'])
            ->middleware('throttle:20,1');
    });
});

// ---- Gösterge paneli: tek istekte tüm özetler (işletme yöneticisi ve personel) ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff',
    ])->group(function () {
        Route::get('dashboard', DashboardController::class);
    });
});

// ---- Park yerlerini CSV'den toplu yükleme ----
Route::prefix('v1')->group(function () {
    Route::middleware([
        'auth:sanctum',
        EnsureAccountIsActive::class,
        EnsureFullAccess::class,
        RequireRole::class.':business_admin,staff',
    ])->group(function () {
        Route::post('parking-lots/{parkingLot}/spots/import', ParkingSpotImportController::class)
            ->whereNumber('parkingLot')
            ->middleware('throttle:20,1');
    });
});

// ---- Platform: sistem günlüğü (yalnızca platform yöneticisi) ----
Route::prefix('v1/platform')->middleware([
    'auth:sanctum',
    EnsureAccountIsActive::class,
    EnsureFullAccess::class,
    RequireRole::class.':platform_admin',
])->group(function () {
    Route::get('system-log', [SystemLogController::class, 'index'])->middleware('throttle:30,1');
});
