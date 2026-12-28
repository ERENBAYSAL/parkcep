<?php

namespace Tests\Feature\Notifications;

use App\Enums\UserRole;
use App\Mail\NoticeMail;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function confirmAt(User $customer, Vehicle $vehicle, int $hour): void
    {
        $start = now()->addDay()->startOfDay()->addHours($hour);

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addHours(2))->assertCreated()->json('data.id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();
    }

    private function inAppCount(User $customer): int
    {
        return DB::table('user_notifications')->where('user_id', $customer->id)->where('type', 'reservation.confirmed')->count();
    }

    private function mailCount(): int
    {
        return Mail::sent(NoticeMail::class)->count();
    }

    public function test_the_categories_follow_the_role_and_start_with_sensible_defaults(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');

        Sanctum::actingAs($customer);
        $list = collect($this->getJson('/api/v1/notification-preferences')->assertOk()->json('data'))->keyBy('key');

        $this->assertSame(['reservations', 'subscriptions', 'payments', 'support'], $list->keys()->all());
        $this->assertTrue($list['reservations']['email']);
        $this->assertTrue($list['reservations']['in_app']);
        $this->assertFalse($list['payments']['email']);
        $this->assertFalse($list['support']['in_app']);
        $this->assertFalse($list['support']['in_app_editable']);

        Sanctum::actingAs($this->gate);
        $keys = collect($this->getJson('/api/v1/notification-preferences')->json('data'))->pluck('key')->all();
        $this->assertSame(['operations', 'support'], $keys);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->getJson('/api/v1/notification-preferences')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_preferences_are_saved_and_validated(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        Sanctum::actingAs($customer);

        $this->putJson('/api/v1/notification-preferences', ['preferences' => [
            'payments' => ['email' => true],
            'reservations' => ['in_app' => false],
            'support' => ['in_app' => true, 'email' => false],
        ]])->assertOk();

        $list = collect($this->getJson('/api/v1/notification-preferences')->json('data'))->keyBy('key');

        $this->assertTrue($list['payments']['email']);
        $this->assertFalse($list['reservations']['in_app']);
        $this->assertTrue($list['reservations']['email'], 'Dokunulmayan alan korunur.');
        $this->assertFalse($list['support']['email']);
        $this->assertFalse($list['support']['in_app'], 'Destek için uygulama içi seçilemez.');

        $this->putJson('/api/v1/notification-preferences', [])->assertStatus(422);
        $this->putJson('/api/v1/notification-preferences', ['preferences' => ['operations' => ['email' => true]]])->assertStatus(422);
        $this->putJson('/api/v1/notification-preferences', ['preferences' => ['payments' => ['email' => 'belki']]])->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.notification_preferences_updated']);
    }

    public function test_events_follow_the_chosen_channels(): void
    {
        Mail::fake();

        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        // Varsayılan: uygulama içi + e-posta.
        $this->confirmAt($customer, $vehicle, 8);
        $this->assertSame(1, $this->inAppCount($customer));
        $this->assertSame(1, $this->mailCount());

        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo($customer->email)
            && str_contains($mail->envelope()->subject, 'Rezervasyonunuz onaylandı'));

        // E-posta kapalı: yalnızca uygulama içi.
        Sanctum::actingAs($customer);
        $this->putJson('/api/v1/notification-preferences', ['preferences' => ['reservations' => ['email' => false]]])->assertOk();

        $this->confirmAt($customer, $vehicle, 12);
        $this->assertSame(2, $this->inAppCount($customer));
        $this->assertSame(1, $this->mailCount());

        // Uygulama içi kapalı, e-posta açık: yalnızca e-posta.
        $this->putJson('/api/v1/notification-preferences', ['preferences' => ['reservations' => ['email' => true, 'in_app' => false]]])->assertOk();

        $this->confirmAt($customer, $vehicle, 16);
        $this->assertSame(2, $this->inAppCount($customer));
        $this->assertSame(2, $this->mailCount());
    }

    public function test_a_broken_mail_server_never_breaks_the_notification(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp kapalı'));

        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        $this->confirmAt($customer, $vehicle, 8);

        $this->assertSame(1, $this->inAppCount($customer));
    }

    public function test_the_account_page_offers_preferences_to_everyone_but_the_platform_admin(): void
    {
        $this->withoutVite();

        $this->actingAs($this->makeUser(UserRole::Customer))->get('/account')
            ->assertOk()->assertSee('notificationPreferences()', false)->assertSee('Bildirim tercihleri');

        $this->actingAs($this->makeUser(UserRole::PlatformAdmin))->get('/account')
            ->assertOk()->assertDontSee('notificationPreferences()', false);
    }
}
