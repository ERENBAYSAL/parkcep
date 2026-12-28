<?php

namespace Tests\Feature\Reservations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReservations;
use Tests\TestCase;

class OperatorActionsTest extends TestCase
{
    use BuildsReservations, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReservationWorld();
        $this->admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
    }

    private function spotUrl($spot): string
    {
        return "/api/v1/parking-lots/{$this->lot->id}/spots/{$spot->id}";
    }

    private function cancelUrl($reservation, $lot = null): string
    {
        return '/api/v1/parking-lots/'.($lot ?? $this->lot)->id."/reservations/{$reservation->id}/cancel";
    }

    public function test_taking_a_spot_out_of_service_warns_about_reservations(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($this->admin);

        $this->patchJson($this->spotUrl($this->spotA), ['status' => 'out_of_service'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'spot_has_reservations')
            ->assertJsonPath('affected_count', 1)
            ->assertJsonPath('affected_reservations.0.id', $reservation->id)
            ->assertJsonPath('affected_reservations.0.customer.name', $customer->name);

        $this->assertSame('available', $this->spotA->fresh()->status->value);

        $this->patchJson($this->spotUrl($this->spotA), ['status' => 'out_of_service', 'acknowledge_conflicts' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'out_of_service')
            ->assertJsonPath('affected_count', 1);

        // Rezervasyon sessizce silinmez veya iptal edilmez.
        $this->assertSame('confirmed', $reservation->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_spot.status_changed']);

        // Hizmet disi yer artik yeni rezervasyon almaz.
        [$other, $otherVehicle] = $this->customerWithVehicle('06AB1234');
        $this->holdAs($other, $otherVehicle, $this->spotA, $end->copy()->addDay(), $end->copy()->addDay()->addHours(2))
            ->assertStatus(422)->assertJsonValidationErrors('parking_spot_id');
    }

    public function test_out_of_service_without_conflicts_needs_no_acknowledgement(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        // Biten ve iptal edilen rezervasyonlar cakisma sayilmaz; baska yerdeki rezervasyon da.
        $past = now()->copy()->subHours(5);
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $past, $past->copy()->addHours(2), 'completed');
        [$start, $end] = $this->window();
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end, 'cancelled');
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($this->admin);

        $this->patchJson($this->spotUrl($this->spotA), ['status' => 'out_of_service'])
            ->assertOk()
            ->assertJsonPath('data.status', 'out_of_service')
            ->assertJsonMissingPath('affected_count');
    }

    public function test_business_admin_cancels_a_reservation_with_a_reason(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        // Musteri iptal siniri (60 dk) icinde: musteri iptal edemez, yonetici edebilir.
        $start = now()->copy()->addMinutes(20);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2));

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$reservation->id}/cancel")
            ->assertStatus(422)->assertJsonPath('code', 'cancellation_window_closed');

        Sanctum::actingAs($this->admin);

        $this->postJson($this->cancelUrl($reservation), [])->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->postJson($this->cancelUrl($reservation), ['reason' => 'Otopark kapandi'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => 'cancelled',
            'cancelled_by_id' => $this->admin->id,
            'cancel_reason' => 'Otopark kapandi',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.cancelled_by_business',
            'user_id' => $this->admin->id,
        ]);

        // Tekrar iptal edilemez.
        $this->postJson($this->cancelUrl($reservation), ['reason' => 'Tekrar'])->assertStatus(409);
    }

    public function test_business_cancellation_access_and_state_rules(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $confirmed = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);
        $inProgress = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $end, 'in_progress');

        // Atanmis ve tum izinleri olan personel bile iptal edemez; yalnizca isletme yoneticisi.
        Sanctum::actingAs($this->staffAt($this->lot, [
            StaffPermission::EditSpots, StaffPermission::QrVerify, StaffPermission::VehicleEntryExit,
            StaffPermission::RecordPayment,
        ]));
        $this->postJson($this->cancelUrl($confirmed), ['reason' => 'x'])->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->postJson($this->cancelUrl($confirmed), ['reason' => 'x'])->assertStatus(403);

        // Baska isletmenin yoneticisi: 404.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->postJson($this->cancelUrl($confirmed), ['reason' => 'x'])->assertStatus(404);

        // Devam eden (iceride olan) arac iptal edilemez.
        Sanctum::actingAs($this->admin);
        $this->postJson($this->cancelUrl($inProgress), ['reason' => 'x'])->assertStatus(409);

        $this->assertSame('confirmed', $confirmed->fresh()->status->value);
        $this->assertSame('in_progress', $inProgress->fresh()->status->value);
    }
}
