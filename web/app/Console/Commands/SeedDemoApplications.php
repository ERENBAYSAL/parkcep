<?php

namespace App\Console\Commands;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Platform yöneticisinin "Başvurular" sayfasını denemek için onay bekleyen örnek firmalar ekler.
 * Firmalar uydurmadır; parolaları demo yöneticisininkiyle aynıdır. Tekrar çalıştırılırsa var olanları atlar.
 */
class SeedDemoApplications extends Command
{
    protected $signature = 'park:demo-applications';

    protected $description = 'Onay bekleyen örnek işletme başvuruları ekler (yalnızca geliştirme ortamı).';

    private const APPLICATIONS = [
        [
            'name' => 'Örnek Marina Otoparkçılık Ltd. Şti.', 'company_type' => 'limited',
            'tax_office' => 'Konak', 'tax_number' => '1000000001', 'phone' => '02320000001', 'email' => 'marina@demo.test',
            'city' => 'İzmir', 'district' => 'Konak', 'address' => 'Örnek Mah. Sahil Cad. No:12',
            'verified' => true, 'phone_verified' => true, 'hours_ago' => 26,
        ],
        [
            'name' => 'Örnek Çarşı Otoparkı', 'company_type' => 'sole',
            'tax_office' => 'Çankaya', 'tax_number' => '1000000002', 'phone' => '03120000002', 'email' => 'carsi@demo.test',
            'city' => 'Ankara', 'district' => 'Çankaya', 'address' => 'Örnek Mah. Çarşı Sok. No:5',
            'verified' => false, 'phone_verified' => false, 'hours_ago' => 5,
        ],
        [
            'name' => 'Örnek Terminal Park A.Ş.', 'company_type' => 'joint_stock',
            'tax_office' => 'Nilüfer', 'tax_number' => '1000000003', 'phone' => '02240000003', 'email' => 'terminal@demo.test',
            'city' => 'Bursa', 'district' => 'Nilüfer', 'address' => 'Örnek Mah. Terminal Bulvarı No:80',
            'verified' => true, 'phone_verified' => false, 'hours_ago' => 1,
        ],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Demo veri üretimi canlı ortamda çalıştırılmaz.');

            return self::FAILURE;
        }

        $demo = User::withoutGlobalScopes()->where('email', 'yonetici@demo.test')->first();

        if ($demo === null) {
            $this->error('Önce demo veriyi yükleyin: php artisan park:seed-demo');

            return self::FAILURE;
        }

        $added = 0;

        foreach (self::APPLICATIONS as $data) {
            if (User::withoutGlobalScopes()->where('email', $data['email'])->exists()) {
                continue;
            }

            DB::transaction(fn () => $this->apply($data, $demo->password));
            $added++;
        }

        $this->info($added > 0 ? "{$added} örnek başvuru eklendi." : 'Örnek başvurular zaten var.');

        return self::SUCCESS;
    }

    private function apply(array $data, string $passwordHash): void
    {
        $at = now()->subHours($data['hours_ago']);

        $business = new Business;
        $business->forceFill([
            ...collect($data)->except(['verified', 'phone_verified', 'hours_ago'])->all(),
            'slug' => Business::uniqueSlug($data['name']),
            'status' => BusinessStatus::Pending,
            'phone_verified_at' => $data['phone_verified'] ? $at : null,
            'created_at' => $at,
        ])->save();

        $admin = new User(['name' => $data['name'], 'email' => $data['email']]);
        $admin->forceFill([
            'password' => $passwordHash,
            'role' => UserRole::BusinessAdmin,
            'business_id' => $business->id,
            'is_active' => true,
            'activated_at' => $at,
            'email_verified_at' => $data['verified'] ? $at : null,
        ])->save();

        AuditLog::record('business.registered', $business, ['admin_user_id' => $admin->id, 'demo' => true], $business->id, $admin);
    }
}
