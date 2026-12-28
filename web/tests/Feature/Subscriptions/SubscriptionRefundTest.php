<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\UserRole;
use App\Models\SubscriptionRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class SubscriptionRefundTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    /** Haftalik abonelik (500 TL = 50000 kurus) satar; id doner. */
    private function sell(string $plate = '34ABC123', array $extra = []): int
    {
        [$customer] = $this->customerWithVehicle($plate);

        return $this->createSubscription($customer, $plate, 'week', $extra)->assertCreated()->json('data.id');
    }

    private function cancel(int $id): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson($this->lotUrl("subscriptions/{$id}/cancel"), ['reason' => 'Musteri vazgecti']);
    }

    private function setPolicy(string $mode, int $percent): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->patchJson($this->lotUrl('refund-settings'), ['mode' => $mode, 'percent' => $percent]);
    }

    private function revenue(): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->report('revenue', ['date_from' => $this->istanbulDate(-6), 'date_to' => $this->istanbulDate(2)]);
    }

    public function test_the_default_policy_refunds_everything_and_keeps_the_previous_revenue_behaviour(): void
    {
        $id = $this->sell();

        $this->cancel($id)
            ->assertOk()
            ->assertJsonPath('refund.status', 'pending')
            ->assertJsonPath('refund.mode', 'fixed_percent')
            ->assertJsonPath('refund.percent', 100)
            ->assertJsonPath('refund.price_kurus', 50000)
            ->assertJsonPath('refund.refund_kurus', 50000)
            ->assertJsonPath('refund.retained_kurus', 0)
            ->assertJsonPath('refund.refund_formatted', '500,00 TL');

        $this->assertDatabaseCount('subscription_refunds', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.cancelled']);

        $this->revenue()
            ->assertOk()
            ->assertJsonPath('summary.collected_kurus', 0)
            ->assertJsonPath('summary.cancelled_subscription_sales_kurus', 50000)
            ->assertJsonPath('summary.cancellation_retained_kurus', 0)
            ->assertJsonPath('summary.refunds_pending_kurus', 50000)
            ->assertJsonPath('meta.total', 1);

        // Ikinci iptal yeni kayit uretmez.
        $this->cancel($id)->assertStatus(409);
        $this->assertDatabaseCount('subscription_refunds', 1);
    }

    public function test_a_partial_refund_keeps_the_rest_as_a_cancellation_fee(): void
    {
        $this->setPolicy('fixed_percent', 60)
            ->assertOk()
            ->assertJsonPath('data.refund_settings.mode', 'fixed_percent')
            ->assertJsonPath('data.refund_settings.percent', 60);

        $this->cancel($this->sell())
            ->assertOk()
            ->assertJsonPath('refund.refund_kurus', 30000)
            ->assertJsonPath('refund.retained_kurus', 20000)
            ->assertJsonPath('refund.status', 'pending');

        $report = $this->revenue()
            ->assertOk()
            ->assertJsonPath('summary.collected_kurus', 20000)
            ->assertJsonPath('summary.cancellation_retained_kurus', 20000)
            ->assertJsonPath('summary.cash_kurus', 20000)
            ->assertJsonPath('summary.refunds_pending_kurus', 30000)
            ->assertJsonPath('meta.total', 2);

        $this->assertSame(
            ['subscription' => 1, 'retained' => 1],
            collect($report->json('data'))->pluck('kind')->countBy()->all()
        );
    }

    public function test_no_refund_policy_keeps_the_whole_payment(): void
    {
        $this->setPolicy('none', 0)->assertOk();

        $this->cancel($this->sell())
            ->assertOk()
            ->assertJsonPath('refund.status', 'not_eligible')
            ->assertJsonPath('refund.eligible', false)
            ->assertJsonPath('refund.refund_kurus', 0)
            ->assertJsonPath('refund.retained_kurus', 50000);

        $this->revenue()
            ->assertOk()
            ->assertJsonPath('summary.collected_kurus', 50000)
            ->assertJsonPath('summary.refunds_pending_kurus', 0);
    }

    public function test_prorated_refunds_follow_the_unused_time_and_the_preview_matches(): void
    {
        $this->setPolicy('prorated', 100)->assertOk();

        // Abonelik dakika basinda baslar; hesap tam saatlerle yapilsin diye zaman dakikaya sabitlenir.
        $this->travelTo(now()->startOfMinute());
        $id = $this->sell();

        // 7 gunluk aboneligin yarisi (84 saat) kullanildi.
        $this->travel(84)->hours();

        Sanctum::actingAs($this->admin);
        $preview = $this->getJson($this->lotUrl("subscriptions/{$id}/refund-preview"))
            ->assertOk()
            ->assertJsonPath('data.refund_kurus', 25000)
            ->assertJsonPath('data.retained_kurus', 25000)
            ->assertJsonPath('data.eligible', true)
            ->json('data');

        $this->cancel($id)
            ->assertOk()
            ->assertJsonPath('refund.refund_kurus', $preview['refund_kurus'])
            ->assertJsonPath('refund.retained_kurus', $preview['retained_kurus']);

        // Kullanilmayan sure orani x %80: 3/4 kalan -> 50000 x 0.75 x 0.8 = 30000
        $this->setPolicy('prorated', 80)->assertOk();
        $this->travelTo(now()->startOfMinute());
        $second = $this->sell('06AB1234');
        $this->travel(42)->hours();

        Sanctum::actingAs($this->admin);
        $this->getJson($this->lotUrl("subscriptions/{$second}/refund-preview"))
            ->assertOk()
            ->assertJsonPath('data.refund_kurus', 30000);

        // Eski kayit, sonradan degisen kuraldan etkilenmez.
        $this->assertSame('prorated', SubscriptionRefund::withoutGlobalScopes()->where('subscription_id', $id)->value('mode'));
        $this->assertSame(100, (int) SubscriptionRefund::withoutGlobalScopes()->where('subscription_id', $id)->value('percent'));
    }

    public function test_a_subscription_that_has_not_started_is_fully_unused(): void
    {
        $this->setPolicy('prorated', 100)->assertOk();

        $id = $this->sell('34ABC123', ['starts_at' => now()->addDays(2)->toIso8601String()]);

        $this->cancel($id)->assertOk()->assertJsonPath('refund.refund_kurus', 50000);
    }

    public function test_pending_refunds_can_be_marked_completed_once(): void
    {
        $this->cancel($this->sell('34ABC123'))->assertOk();
        $this->setPolicy('none', 0)->assertOk();
        $this->cancel($this->sell('06AB1234'))->assertOk();

        $pending = SubscriptionRefund::withoutGlobalScopes()->where('status', 'pending')->firstOrFail();
        $notEligible = SubscriptionRefund::withoutGlobalScopes()->where('status', 'not_eligible')->firstOrFail();

        Sanctum::actingAs($this->admin);

        $this->postJson($this->lotUrl("refunds/{$pending->id}/complete"), [])->assertStatus(422)->assertJsonValidationErrors('method');
        $this->postJson($this->lotUrl("refunds/{$pending->id}/complete"), ['method' => 'cheque'])->assertStatus(422);

        $this->postJson($this->lotUrl("refunds/{$pending->id}/complete"), ['method' => 'card', 'note' => 'Kart iadesi yapildi'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed_method', 'card')
            ->assertJsonPath('data.completed_by.id', $this->admin->id)
            ->assertJsonPath('data.note', 'Kart iadesi yapildi');

        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.refund_completed']);

        // Ikinci kez ve iadesi olmayan kayit tamamlanamaz.
        $this->postJson($this->lotUrl("refunds/{$pending->id}/complete"), ['method' => 'cash'])
            ->assertStatus(409)->assertJsonPath('code', 'refund_not_pending');
        $this->postJson($this->lotUrl("refunds/{$notEligible->id}/complete"), ['method' => 'cash'])
            ->assertStatus(409)->assertJsonPath('code', 'refund_not_pending');

        // Tamamlanmak gelir hesabini degistirmez.
        $this->revenue()->assertOk()->assertJsonPath('summary.refunds_pending_kurus', 0);
    }

    public function test_the_refund_list_filters_by_status(): void
    {
        $this->cancel($this->sell('34ABC123'))->assertOk();
        $this->setPolicy('none', 0)->assertOk();
        $this->cancel($this->sell('06AB1234'))->assertOk();

        Sanctum::actingAs($this->admin);

        $this->getJson($this->lotUrl('refunds'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->lotUrl('refunds?status=pending'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subscription.plate', '34ABC123')
            ->assertJsonPath('data.0.refund_kurus', 50000);
        $this->getJson($this->lotUrl('refunds?status=not_eligible'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->lotUrl('refunds?status=completed'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->lotUrl('refunds?status=bogus'))->assertStatus(422);
    }

    public function test_settings_validation_and_access(): void
    {
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $id = $this->sell();

        $this->setPolicy('weird', 50)->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->setPolicy('fixed_percent', 101)->assertStatus(422)->assertJsonValidationErrors('percent');
        $this->setPolicy('fixed_percent', -1)->assertStatus(422)->assertJsonValidationErrors('percent');

        $this->app['auth']->forgetGuards();
        $this->patchJson($this->lotUrl('refund-settings'), ['mode' => 'none', 'percent' => 0])->assertStatus(401);

        foreach ([$this->gate, $this->makeUser(UserRole::Customer), $this->makeUser(UserRole::PlatformAdmin)] as $denied) {
            Sanctum::actingAs($denied);
            $this->patchJson($this->lotUrl('refund-settings'), ['mode' => 'none', 'percent' => 0])->assertStatus(403);
            $this->getJson($this->lotUrl('refunds'))->assertStatus(403);
            $this->getJson($this->lotUrl("subscriptions/{$id}/refund-preview"))->assertStatus(403);
        }

        Sanctum::actingAs($outsider);
        $this->patchJson($this->lotUrl('refund-settings'), ['mode' => 'none', 'percent' => 0])->assertStatus(404);
        $this->getJson($this->lotUrl('refunds'))->assertStatus(404);

        $this->assertSame('fixed_percent', $this->lot->fresh()->subscription_refund_mode);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'parking_lot.refund_settings_updated']);

        // Basarili guncelleme denetim kaydina yazilir.
        $this->setPolicy('prorated', 70)->assertOk()->assertJsonPath('data.refund_settings.mode', 'prorated');
        $this->assertSame('prorated', $this->lot->fresh()->subscription_refund_mode);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.refund_settings_updated']);
    }

    public function test_refund_records_cannot_be_tampered_with(): void
    {
        $this->cancel($this->sell())->assertOk();

        $refund = SubscriptionRefund::withoutGlobalScopes()->firstOrFail();

        foreach ([
            function () use ($refund) {
                $refund->refund_kurus = 1;
                $refund->save();
            },
            function () use ($refund) {
                $refund->status = 'completed';
                $refund->price_kurus = 1;
                $refund->save();
            },
            fn () => $refund->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Degistirilemez iade kaydi degistirilebildi.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(50000, (int) $refund->fresh()->refund_kurus);
        $this->assertSame('pending', $refund->fresh()->status);
    }
}
