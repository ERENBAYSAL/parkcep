<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Kategori bazlı bildirim tercihleri (uygulama içi / e-posta). Güvenlik e-postaları kapatılamaz ve burada yer almaz. */
class NotificationPreferenceService
{
    public const CATEGORIES = [
        'reservations' => [
            'label' => 'Rezervasyonlar',
            'description' => 'Onay, hatırlatma, iptal, değişiklik ve gelmedi bildirimleri',
            'roles' => ['customer'],
            'email' => true,
            'in_app_editable' => true,
        ],
        'subscriptions' => [
            'label' => 'Abonelikler',
            'description' => 'Aboneliğinizin süresi dolmak üzere veya sona erdi',
            'roles' => ['customer'],
            'email' => true,
            'in_app_editable' => true,
        ],
        'payments' => [
            'label' => 'Ücret ve ödeme',
            'description' => 'Çıkış ücreti ve ödeme kayıtları',
            'roles' => ['customer'],
            'email' => false,
            'in_app_editable' => true,
        ],
        'operations' => [
            'label' => 'İşletme uyarıları',
            'description' => 'Reddedilen müşteri uzatma istekleri gibi operasyon uyarıları',
            'roles' => ['business_admin', 'staff'],
            'email' => false,
            'in_app_editable' => true,
        ],
        'support' => [
            'label' => 'Destek yanıtları',
            'description' => 'Geri bildirimlerinize gelen yanıtlar (yalnızca e-posta; uygulama içinde Geri bildirim sayfasında görünür)',
            'roles' => ['business_admin', 'staff', 'customer'],
            'email' => true,
            'in_app_editable' => false,
        ],
    ];

    /**
     * Bildirim türünden (ör. "reservation.confirmed") kategori bulur. Tanınmayan tür için null döner:
     * böyle bir bildirim her zaman uygulama içine yazılır, e-posta gitmez (hiçbir bildirim kaybolmaz).
     */
    public function categoryOfType(string $type): ?string
    {
        return match (true) {
            $type === 'reservation.extension_rejected' => 'operations',
            str_starts_with($type, 'reservation.') => 'reservations',
            str_starts_with($type, 'subscription.') => 'subscriptions',
            str_starts_with($type, 'session.'), str_starts_with($type, 'payment.'), str_starts_with($type, 'parking.') => 'payments',
            default => null,
        };
    }

    /** @return array<string, array> Kullanıcının rolüne uygun kategoriler. */
    public function categoriesFor(User $user): array
    {
        return array_filter(self::CATEGORIES, fn (array $def) => in_array($user->role->value, $def['roles'], true));
    }

    /** @return array{email: bool, in_app: bool} */
    public function resolve(int $userId, string $category): array
    {
        $def = self::CATEGORIES[$category] ?? null;

        if ($def === null) {
            return ['email' => false, 'in_app' => true];
        }

        $row = DB::table('notification_preferences')->where('user_id', $userId)->where('category', $category)->first();

        return [
            'email' => $row ? (bool) $row->email : $def['email'],
            'in_app' => $def['in_app_editable'] ? ($row ? (bool) $row->in_app : true) : false,
        ];
    }

    /** Ekranda gösterilen liste. */
    public function listFor(User $user): array
    {
        $list = [];

        foreach ($this->categoriesFor($user) as $key => $def) {
            $list[] = [
                'key' => $key,
                'label' => $def['label'],
                'description' => $def['description'],
                'in_app_editable' => $def['in_app_editable'],
            ] + $this->resolve($user->id, $key);
        }

        return $list;
    }

    /** @param array<string, array{email?: bool, in_app?: bool}> $input */
    public function save(User $user, array $input): void
    {
        foreach ($input as $key => $choice) {
            $def = self::CATEGORIES[$key];
            $current = $this->resolve($user->id, $key);

            $values = [
                'email' => array_key_exists('email', $choice) ? (bool) $choice['email'] : $current['email'],
                'in_app' => $def['in_app_editable'] && array_key_exists('in_app', $choice) ? (bool) $choice['in_app'] : $current['in_app'],
                'updated_at' => now(),
            ];

            $query = DB::table('notification_preferences')->where('user_id', $user->id)->where('category', $key);

            if ($query->exists()) {
                $query->update($values);
            } else {
                DB::table('notification_preferences')->insert($values + ['user_id' => $user->id, 'category' => $key, 'created_at' => now()]);
            }
        }
    }
}
