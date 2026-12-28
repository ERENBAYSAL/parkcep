<?php

namespace Tests\Feature\Notifications;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function notificationsOf(User $user, ?string $type = null): Collection
    {
        $query = UserNotification::where('user_id', $user->id)->orderBy('id');

        if ($type !== null) {
            $query->where('type', $type);
        }

        return $query->get();
    }

    public function test_confirmation_notifies_only_the_owner_once(): void
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $id = $this->holdAs($owner, $vehicle, $this->spotA, $start, $end)->assertCreated()->json('data.id');

        // Onaylanmamis kilit icin bildirim yok.
        $this->assertCount(0, $this->notificationsOf($owner));

        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();

        $list = $this->notificationsOf($owner);
        $this->assertCount(1, $list);

        $notification = $list->first();
        $this->assertSame('reservation.confirmed', $notification->type);
        $this->assertNull($notification->read_at);
        $this->assertSame($id, $notification->data['reservation_id']);
        $this->assertStringContainsString('Merkez', $notification->body);
        $this->assertStringContainsString('A01', $notification->body);

        $this->assertCount(0, $this->notificationsOf($other));
    }

    public function test_the_same_event_never_creates_a_second_notification(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        $service = app(NotificationService::class);

        $this->assertTrue($service->reservationConfirmed($reservation));
        $this->assertFalse($service->reservationConfirmed($reservation));
        $this->assertFalse($service->reservationConfirmed($reservation));

        $this->assertCount(1, $this->notificationsOf($customer, 'reservation.confirmed'));
    }

    public function test_cancellations_notify_the_customer_and_releasing_a_hold_does_not(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();
        $this->postJson("/api/v1/reservations/{$id}/cancel", ['reason' => 'Plan degisti'])->assertOk();

        $cancelled = $this->notificationsOf($customer, 'reservation.cancelled');
        $this->assertCount(1, $cancelled);
        $this->assertStringContainsString('iptal edildi', $cancelled->first()->body);
        $this->assertStringNotContainsString('işletme', $cancelled->first()->body);
        $this->assertSame('customer', $cancelled->first()->data['cancelled_by']);

        // Onaylanmamis kilidi birakmak iptal bildirimi uretmez.
        $holdId = $this->holdAs(
            $customer, $vehicle, $this->spotB, $end->copy()->addDay(), $end->copy()->addDay()->addHours(2)
        )->assertCreated()->json('data.id');
        $this->postJson("/api/v1/reservations/{$holdId}/cancel")->assertOk();

        $this->assertCount(1, $this->notificationsOf($customer, 'reservation.cancelled'));
        $this->assertCount(1, $this->notificationsOf($customer, 'reservation.confirmed'));
    }

    public function test_a_cancellation_by_the_business_includes_the_reason(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("reservations/{$reservation->id}/cancel"), ['reason' => 'Otopark bakıma alındı'])
            ->assertOk();

        $notification = $this->notificationsOf($customer, 'reservation.cancelled')->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('işletme tarafından iptal edildi', $notification->body);
        $this->assertStringContainsString('Otopark bakıma alındı', $notification->body);
        $this->assertSame('business', $notification->data['cancelled_by']);

        // Islemi yapan yonetici kendi islemi icin bildirim almaz.
        $this->assertCount(0, $this->notificationsOf($this->admin));
    }

    public function test_extensions_notify_the_customer_whoever_requests_them(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$reservation->id}/extend", ['extra_minutes' => 60])->assertOk();
        $this->postJson("/api/v1/reservations/{$reservation->id}/extend", ['extra_minutes' => 30])->assertOk();

        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl("reservations/{$reservation->id}/extend"), ['extra_minutes' => 15])->assertOk();

        $list = $this->notificationsOf($customer, 'reservation.extended');
        $this->assertCount(3, $list);
        $this->assertStringContainsString('uzatıldı', $list->first()->title);
        $this->assertStringContainsString('yeni bitiş', $list->first()->body);
    }

    public function test_a_rejected_customer_extension_alerts_the_lots_operators(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $mine = $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end);
        $nextStart = $end->copy()->addMinutes(30);
        $this->reservation($this->lot, $this->spotA, $c2, $v2, $nextStart, $nextStart->copy()->addHours(2));

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $qrOnly = $this->staffAt($this->lot, [StaffPermission::QrVerify]);
        $unassigned = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));

        $type = 'reservation.extension_rejected';
        $url = "/api/v1/reservations/{$mine->id}/extend";

        Sanctum::actingAs($c1);
        $this->postJson($url, ['extra_minutes' => 60])->assertStatus(409);

        // Yonetici ve atanmis giris-cikis personeli uyarilir.
        foreach ([$this->admin, $this->gate] as $operator) {
            $list = $this->notificationsOf($operator, $type);
            $this->assertCount(1, $list);
            $this->assertStringContainsString('34ABC123', $list->first()->body);
            $this->assertStringContainsString('en fazla 30 dakika', mb_strtolower($list->first()->body));
        }

        // Izinsiz, baska otoparka atanmis, baska isletmeye ait kullanici ve musteriler uyarilmaz.
        foreach ([$qrOnly, $unassigned, $outsider, $c1, $c2] as $bystander) {
            $this->assertCount(0, $this->notificationsOf($bystander, $type));
        }

        // Ayni istek tekrarlanirsa yeni bildirim olusmaz; farkli talep yeni bildirimdir.
        $this->postJson($url, ['extra_minutes' => 60])->assertStatus(409);
        $this->assertCount(1, $this->notificationsOf($this->admin, $type));

        $this->postJson($url, ['extra_minutes' => 45])->assertStatus(409);
        $this->assertCount(2, $this->notificationsOf($this->admin, $type));
        $this->assertCount(2, $this->notificationsOf($this->gate, $type));

        // Personelin kendi reddedilen denemesi icin bildirim uretilmez (uyari yanitin icindedir).
        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl("reservations/{$mine->id}/extend"), ['extra_minutes' => 75])->assertStatus(409);
        $this->assertCount(2, $this->notificationsOf($this->admin, $type));
        $this->assertCount(2, $this->notificationsOf($this->gate, $type));
    }

    public function test_no_show_notifies_the_customer(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            now()->copy()->subMinutes(20), now()->copy()->addMinutes(100)
        );

        $this->artisan('park:process-reservations')->assertSuccessful();
        $this->artisan('park:process-reservations')->assertSuccessful();

        $list = $this->notificationsOf($customer, 'reservation.no_show');
        $this->assertCount(1, $list);
        $this->assertStringContainsString('gelinmedi', $list->first()->body);
    }

    public function test_reminders_are_sent_once_and_never_for_cancelled_reservations(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$c3, $v3] = $this->customerWithVehicle('35DE4567');
        $spotC = $this->makeSpot($this->lot, 'A03');

        $far = now()->copy()->addHours(3);
        $a = $this->reservation($this->lot, $this->spotA, $c1, $v1, $far, $far->copy()->addHours(2));
        $b = $this->reservation($this->lot, $this->spotB, $c2, $v2, $far, $far->copy()->addHours(2));

        // 90 dakika sonrasina, yani 2 saatten kisa sureyle once yapilmis rezervasyon.
        $short = now()->copy()->addMinutes(90);
        $this->reservation($this->lot, $spotC, $c3, $v3, $short, $short->copy()->addHours(2));

        $this->artisan('park:send-notifications')->assertSuccessful();
        $this->assertSame(0, UserNotification::where('type', 'reservation.reminder')->count());

        // Baslangica 119 dakika kaldi.
        $this->travel(61)->minutes();

        Sanctum::actingAs($c2);
        $this->postJson("/api/v1/reservations/{$b->id}/cancel")->assertOk();

        $this->artisan('park:send-notifications')->assertSuccessful();
        $this->artisan('park:send-notifications')->assertSuccessful();

        $reminders = $this->notificationsOf($c1, 'reservation.reminder');
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('2 saat', $reminders->first()->body);
        $this->assertStringContainsString('A01', $reminders->first()->body);

        // Iptal edilmis rezervasyona ve 2 saatten kisa sureyle once yapilana hatirlatma gitmez.
        $this->assertCount(0, $this->notificationsOf($c2, 'reservation.reminder'));
        $this->assertCount(0, $this->notificationsOf($c3, 'reservation.reminder'));

        // Hatirlatmadan sonra iptal edilirse okunmamis hatirlatma geri cekilir.
        Sanctum::actingAs($c1);
        $this->postJson("/api/v1/reservations/{$a->id}/cancel")->assertOk();

        $this->assertCount(0, $this->notificationsOf($c1, 'reservation.reminder'));
        $this->assertCount(1, $this->notificationsOf($c1, 'reservation.cancelled'));
    }

    public function test_subscription_notices(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        $make = function (string $period, $start, $end, $cancelled = null) use ($customer, $vehicle) {
            $subscription = $this->insertSubscription($this->lot, $customer, $vehicle, $start, $end, null, $cancelled);
            $subscription->forceFill(['period' => $period])->save();

            return $subscription;
        };

        $dayExpiring = $make('day', now()->copy()->subHours(21), now()->copy()->addHours(2));
        $make('day', now()->copy()->subHours(19), now()->copy()->addHours(5));
        $weekExpiring = $make('week', now()->copy()->subDays(5), now()->copy()->addHours(36));
        $make('week', now()->copy()->subDays(2), now()->copy()->addDays(5));
        $monthExpiring = $make('month', now()->copy()->subDays(28), now()->copy()->addDays(2));
        $make('month', now()->copy()->subDays(20), now()->copy()->addDays(4));
        $make('week', now()->copy()->subDays(5), now()->copy()->addHour(), now()->copy()->subHour());
        $expired = $make('week', now()->copy()->subDays(8), now()->copy()->subDay());
        $make('week', now()->copy()->subDays(20), now()->copy()->subDays(10));

        $this->artisan('park:send-notifications')->assertSuccessful();
        $this->artisan('park:send-notifications')->assertSuccessful();

        $ids = fn (string $type) => $this->notificationsOf($customer, $type)
            ->map(fn ($n) => $n->data['subscription_id'])
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect([$dayExpiring->id, $weekExpiring->id, $monthExpiring->id])->sort()->values()->all(),
            $ids('subscription.expiring')
        );
        $this->assertSame([$expired->id], $ids('subscription.expired'));
    }

    public function test_fee_and_payment_notifications_reach_the_customer(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(3));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertCreated()->json('data.id');

        $this->travel(65)->minutes();

        $this->checkoutSession($id)->assertOk();
        $this->checkoutSession($id)->assertOk();

        $fees = $this->notificationsOf($customer, 'session.fee');
        $this->assertCount(1, $fees);
        $this->assertStringContainsString('65,00 TL', $fees->first()->body);
        $this->assertStringContainsString('1 sa 5 dk', $fees->first()->body);
        $this->assertCount(0, $this->notificationsOf($customer, 'payment.created'));

        $this->payFor($id)->assertCreated();

        $payments = $this->notificationsOf($customer, 'payment.created');
        $this->assertCount(1, $payments);
        $this->assertStringContainsString('65,00 TL', $payments->first()->body);
        $this->assertStringContainsString('nakit', $payments->first()->body);

        // Musterisi bilinmeyen (rezervasyonsuz, aboneliksiz) arac kimseye bildirim uretmez.
        $before = UserNotification::count();

        $walk = $this->enterWalkIn('06ZZ999', $this->spotB)->assertCreated()->json('data.id');
        $this->travel(30)->minutes();
        $this->checkoutSession($walk)->assertOk();
        $this->payFor($walk)->assertCreated();

        $this->assertSame($before, UserNotification::count());
    }

    public function test_subscription_sessions_notify_the_subscriber(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2));

        $id = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');
        $this->travel(2)->hours();
        $this->checkoutSession($id)->assertOk();

        $fees = $this->notificationsOf($customer, 'session.fee');
        $this->assertCount(1, $fees);
        $this->assertStringContainsString('0,00 TL', $fees->first()->body);
        $this->assertStringContainsString('ödeme gerekmez', $fees->first()->body);
    }
}
