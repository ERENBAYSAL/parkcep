<?php

namespace App\Console\Commands;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Demo hesaplarini tamamlar ve hepsinin parolasini tek bir (sorulan) parolaya esitler.
 * Yalnizca gelistirme ortami icindir; parola hicbir yere yazilmaz, ekrana basilmaz.
 */
class DemoAccounts extends Command
{
    protected $signature = 'park:demo-accounts';

    protected $description = 'Demo hesapları tamamlar, hepsinin parolasını tek parolaya eşitler ve hesap tablosunu gösterir.';

    private const MAIN_SLUG = 'demo-otopark';

    private const SECOND_SLUG = 'demo-ikinci-isletme';

    /** Elle denenecek temel hesaplar; diger demo hesaplar testler icindir. */
    private const CORE = ['platform@demo.test', 'yonetici@demo.test', 'personel1@demo.test', 'musteri1@demo.test'];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Demo hesaplar canlı ortamda oluşturulmaz.');

            return self::FAILURE;
        }

        $main = Business::where('slug', self::MAIN_SLUG)->first();

        if ($main === null) {
            $this->error('Önce demo veriyi yükleyin: php artisan park:seed-demo');

            return self::FAILURE;
        }

        $this->line('Tüm demo hesaplar bu parolayı kullanacak (en az 10 karakter; büyük harf, küçük harf ve rakam).');
        $password = (string) $this->secret('Demo hesapları için yeni parola');

        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->build($main, $password));

        $this->info('Hesaplar hazır. Hepsinin parolası az önce girdiğiniz parola.');
        $this->listAccounts();
        $this->newLine();
        $this->line('Yöneticiler (platform ve işletme) ilk girişte iki aşamalı doğrulamayı kurar: her hesap için telefondaki authenticator uygulamasına ayrı bir kayıt eklenir.');
        $this->line('Müşteri hesapları da web panelinden kullanılabilir (Araçlarım, Aboneliklerim).');

        return self::SUCCESS;
    }

    private function build(Business $main, string $password): void
    {
        $second = $this->secondBusiness();
        $merkez = ParkingLot::withoutGlobalScopes()->where('business_id', $main->id)->orderBy('id')->firstOrFail();
        $secondLot = ParkingLot::withoutGlobalScopes()->where('business_id', $second->id)->orderBy('id')->firstOrFail();

        $accounts = [
            ['platform@demo.test', 'Platform Yöneticisi', UserRole::PlatformAdmin, null, [], null, true],
            ['yonetici2@demo.test', 'Kemal Başaran', UserRole::BusinessAdmin, $second, [], null, true],
            ['odeme@demo.test', 'Ödeme Personeli', UserRole::Staff, $main, [StaffPermission::RecordPayment], $merkez, true],
            ['gelir@demo.test', 'Gelir Raporu Personeli', UserRole::Staff, $main, [StaffPermission::ViewRevenueReports], $merkez, true],
            ['duzenleyici@demo.test', 'Park Yeri Düzenleyici', UserRole::Staff, $main, [StaffPermission::EditSpots], $merkez, true],
            ['pasif@demo.test', 'Pasif Personel', UserRole::Staff, $main, [StaffPermission::VehicleEntryExit], $merkez, false],
        ];

        foreach ($accounts as [$email, $name, $role, $business, $permissions, $lot, $active]) {
            $user = User::where('email', $email)->first();

            if ($user === null) {
                $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
                $user->forceFill([
                    'role' => $role,
                    'business_id' => $business?->id,
                    'activated_at' => now(),
                    'email_verified_at' => now(),
                ]);
            }

            $user->forceFill(['is_active' => $active]);
            $user->save();

            foreach ($permissions as $permission) {
                $user->permissions()->firstOrCreate(['permission' => $permission->value]);
            }

            if ($lot !== null) {
                $user->assignedParkingLots()->syncWithoutDetaching([$lot->id]);
            }
        }

        // Ikinci isletmenin yoneticisi baska bir otoparka sahip olmalidir.
        unset($secondLot);

        // Tum demo hesaplarin parolasi esitlenir; acik oturumlar kapanir.
        User::where('email', 'like', '%@demo.test')->get()->each(function (User $user) use ($password) {
            $user->password = $password;
            $user->save();
            $user->tokens()->delete();
        });
    }

    private function secondBusiness(): Business
    {
        $business = Business::firstOrCreate(
            ['slug' => self::SECOND_SLUG],
            ['name' => 'Demo İkinci İşletme', 'status' => 'active'],
        );

        if (ParkingLot::withoutGlobalScopes()->where('business_id', $business->id)->doesntExist()) {
            $lot = $business->parkingLots()->create([
                'name' => 'İkinci İşletme Otoparkı',
                'address' => 'Atatürk Bulvarı No:5, Çankaya / Ankara',
            ]);

            $rows = [];

            for ($i = 1; $i <= 8; $i++) {
                $rows[] = [
                    'business_id' => $business->id,
                    'parking_lot_id' => $lot->id,
                    'code' => 'A'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                    'status' => 'available',
                    'grid_row' => 1,
                    'grid_col' => $i,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('parking_spots')->insert($rows);

            Tariff::forceCreate([
                'business_id' => $business->id,
                'parking_lot_id' => $lot->id,
                'pricing_model' => 'hourly',
                'hourly_rate_kurus' => 5000,
                'free_minutes' => 10,
                'effective_from' => now()->subDay(),
            ]);
        }

        return $business;
    }

    private function listAccounts(): void
    {
        $users = User::query()
            ->whereIn('email', self::CORE)
            ->with(['business', 'permissions', 'assignedParkingLots'])
            ->orderByRaw("FIELD(role, 'platform_admin', 'business_admin', 'staff', 'customer')")
            ->orderBy('email')
            ->get();

        $this->table(
            ['E-posta', 'Ünvan', 'İşletme', 'Web girişi', '2FA', 'İzinler / otoparklar'],
            $users->map(fn (User $user) => [
                $user->email,
                $user->role->label(),
                $user->business?->name ?? '—',
                match (true) {
                    $user->isCustomer() => 'Evet (müşteri paneli)',
                    ! $user->is_active => 'Hayır (pasif)',
                    default => 'Evet',
                },
                $user->requiresTwoFactor() ? ($user->hasTwoFactorEnabled() ? 'Kurulu' : 'İlk girişte') : '—',
                $user->isStaff()
                    ? $user->permissions->map(fn ($p) => $p->permission->value)->implode(', ')
                        .' | '.$user->assignedParkingLots->pluck('name')->implode(', ')
                    : '',
            ])->all(),
        );
    }
}
