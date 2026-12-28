<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function seedNotification(User $user, string $key): int
    {
        return DB::table('user_notifications')->insertGetId([
            'user_id' => $user->id,
            'type' => 'reservation.confirmed',
            'title' => 'Baslik',
            'body' => 'Govde '.$key,
            'data' => json_encode(['key' => $key]),
            'dedupe_key' => $key,
            'created_at' => now(),
        ]);
    }

    public function test_the_notification_center_api(): void
    {
        [$user] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');

        $this->getJson('/api/v1/notifications')->assertStatus(401);

        $first = $this->seedNotification($user, 'a');
        $second = $this->seedNotification($user, 'b');
        $third = $this->seedNotification($user, 'c');
        $foreign = $this->seedNotification($other, 'x');

        Sanctum::actingAs($user);

        // Liste yeniden eskiye sirali ve yalnizca kendi bildirimlerini icerir.
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $third)
            ->assertJsonPath('data.2.id', $first)
            ->assertJsonPath('data.0.read', false)
            ->assertJsonPath('data.0.data.key', 'c')
            ->assertJsonPath('unread_count', 3);

        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 3);

        // Okundu isaretleme tekrarlansa da zaman degismez.
        $readAt = $this->postJson("/api/v1/notifications/{$second}/read")
            ->assertOk()
            ->assertJsonPath('data.read', true)
            ->json('data.read_at');

        $this->travel(5)->minutes();

        $this->postJson("/api/v1/notifications/{$second}/read")->assertOk()->assertJsonPath('data.read_at', $readAt);

        $this->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 2);

        $this->getJson('/api/v1/notifications?unread=abc')->assertStatus(422);

        // Baska kullanicinin bildirimi 404; hicbir sey degismez.
        $this->postJson("/api/v1/notifications/{$foreign}/read")->assertStatus(404);
        $this->assertNull(UserNotification::find($foreign)->read_at);

        $this->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('marked', 2)
            ->assertJsonPath('unread_count', 0);

        $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(3, 'data');

        // Bildirimler silinmez; baska kullanicinin bildirimi etkilenmedi.
        $this->assertSame(4, UserNotification::count());
        $this->assertNull(UserNotification::find($foreign)->read_at);

        // Personel de kendi bildirimlerini ayni uclarla yonetir.
        $staffNotification = $this->seedNotification($this->gate, 's');

        Sanctum::actingAs($this->gate);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $staffNotification);
        $this->postJson("/api/v1/notifications/{$first}/read")->assertStatus(404);
    }

    public function test_notification_failures_never_break_core_operations(): void
    {
        // Bildirim kaydi her seferinde hata verir; asil islemler yine de basarili olmalidir.
        $this->partialMock(NotificationService::class, function (MockInterface $mock) {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('store')->andThrow(new RuntimeException('db down'));
        });

        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated()->json('data.id');

        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/v1/reservations/{$id}/extend", ['extra_minutes' => 60])->assertOk();
        $this->postJson("/api/v1/reservations/{$id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, UserNotification::count());
        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'cancelled']);
    }
}
