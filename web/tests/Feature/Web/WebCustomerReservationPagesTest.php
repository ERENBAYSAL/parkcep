<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebCustomerReservationPagesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function customer(): User
    {
        return $this->makeUser(UserRole::Customer, null, ['email_verified_at' => now()]);
    }

    public function test_customers_get_the_reservation_pages_and_menu_entries(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('customer.reservations'))->assertOk()->assertSee('customerReservations()', false);
        $this->actingAs($customer)->get(route('customer.reservations.new'))
            ->assertOk()
            ->assertSee('newReservation()', false)
            ->assertSee('Park yeri')
            ->assertSee('Müsait yerleri göster');
        $this->actingAs($customer)->get(route('customer.pickups'))->assertOk()->assertSee('customerPickups()', false);

        $this->actingAs($customer)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('customer.reservations.new'))
            ->assertSee(route('customer.reservations'))
            ->assertSee(route('customer.pickups'))
            ->assertSee('Teslim yetkililerim')
            ->assertSee('Yeni rezervasyon');
    }

    public function test_the_reservation_pages_are_closed_to_everyone_but_customers(): void
    {
        $business = $this->makeBusiness('A');

        foreach ([$this->makeUser(UserRole::BusinessAdmin, $business), $this->makeUser(UserRole::Staff, $business), $this->makeUser(UserRole::PlatformAdmin)] as $user) {
            foreach (['/my/reservations', '/my/reservations/new', '/my/pickups'] as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }

        auth()->logout();

        foreach (['/my/reservations', '/my/reservations/new', '/my/pickups'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_the_gate_exit_form_offers_registered_pickup_persons(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/gate')
            ->assertOk()
            ->assertSee('ho.authorizedList', false)
            ->assertSee('Aracın sahibinin tanımladığı teslim yetkilisi');
    }
}
