<?php

namespace Tests\Feature\Auth;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Mail\NoticeMail;
use App\Mail\VerifyEmailMail;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class BusinessRegistrationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const URL = '/api/v1/auth/register-business';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutVite();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Örnek Otopark İşletmeciliği Ltd. Şti.',
            'company_type' => 'limited',
            'tax_office' => 'Kadıköy',
            'tax_number' => '123 456 7890',
            'phone' => '0212 000 00 00',
            'email' => 'Bilgi@Ornek.test',
            'city' => 'İstanbul',
            'district' => 'Kadıköy',
            'address' => 'Caferağa Mah. Moda Cad. No:1',
            'password' => 'Firma-Parola-1',
            'password_confirmation' => 'Firma-Parola-1',
        ], $override);
    }

    public function test_a_company_application_waits_for_approval(): void
    {
        $this->postJson(self::URL, $this->payload(['role' => 'platform_admin', 'status' => 'active']))
            ->assertCreated()
            ->assertJsonMissingPath('token');

        $business = Business::firstOrFail();
        $admin = User::where('email', 'bilgi@ornek.test')->firstOrFail();

        $this->assertSame(BusinessStatus::Pending, $business->status);
        $this->assertSame('1234567890', $business->tax_number);
        $this->assertSame('02120000000', $business->phone);
        $this->assertSame(UserRole::BusinessAdmin, $admin->role);
        $this->assertSame($business->id, $admin->business_id);
        Mail::assertSent(VerifyEmailMail::class, fn ($mail) => $mail->hasTo('bilgi@ornek.test'));

        $this->from('/login')
            ->post('/login', ['email' => 'bilgi@ornek.test', 'password' => 'Firma-Parola-1'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'İşletme başvurunuz inceleniyor. Onaylandığında e-posta ile bilgilendirileceksiniz.']);
        $this->assertGuest();
    }

    public function test_the_platform_admin_approves_and_the_company_can_sign_in(): void
    {
        $this->postJson(self::URL, $this->payload())->assertCreated();
        $business = Business::firstOrFail();

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->getJson('/api/v1/platform/overview')->assertJsonPath('data.businesses.pending', 1);
        $this->getJson("/api/v1/platform/businesses/{$business->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.company.tax_number', '1234567890')
            ->assertJsonPath('data.company.type', 'Limited şirket')
            ->assertJsonPath('data.admin_email_verified', false);

        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", ['status' => 'active'])->assertOk();
        Mail::assertSent(NoticeMail::class, fn ($mail) => $mail->hasTo('bilgi@ornek.test'));

        auth()->forgetGuards();
        $this->post('/login', ['email' => 'bilgi@ornek.test', 'password' => 'Firma-Parola-1'])->assertRedirect('/two-factor/setup');
    }

    public function test_a_rejected_company_stays_out_and_may_apply_again(): void
    {
        $this->postJson(self::URL, $this->payload())->assertCreated();
        $business = Business::firstOrFail();

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", ['status' => 'pending'])->assertStatus(422);
        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", ['status' => 'rejected'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');

        $reject = ['status' => 'rejected', 'reason' => 'Vergi numarası doğrulanamadı.'];
        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", $reject)->assertOk();
        Mail::assertSent(NoticeMail::class, fn ($mail) => str_contains($mail->render(), 'Vergi numarası doğrulanamadı.'));
        // Reddetme yalnızca başvuru içindir.
        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", $reject)->assertStatus(422);

        $this->postJson(self::URL, $this->payload(['email' => 'yeni@ornek.test']))->assertCreated();
    }

    public function test_applications_are_listed_by_result(): void
    {
        $this->postJson(self::URL, $this->payload())->assertCreated();
        $business = Business::firstOrFail();
        // Platformun kendi açtığı işletme başvuru değildir.
        $this->makeBusiness('Elle açılan');

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin, null, ['name' => 'Denetçi']));
        $list = '/api/v1/platform/applications';
        $status = "/api/v1/platform/businesses/{$business->id}/status";

        $this->getJson($list)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tax_number', '1234567890')
            ->assertJsonPath('data.0.email_verified', false)
            ->assertJsonPath('data.0.phone_verified', false)
            ->assertJsonPath('counts', ['pending' => 1, 'approved' => 0, 'rejected' => 0]);
        $phone = "/api/v1/platform/businesses/{$business->id}/phone-verification";
        $this->patchJson($phone, ['verified' => true])->assertOk()->assertJsonPath('data.phone_verified', true);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.phone_verified']);
        $this->patchJson($phone, ['verified' => false])->assertOk()->assertJsonPath('data.phone_verified', false);
        $this->getJson('/api/v1/platform/businesses')->assertJsonCount(1, 'data');
        $this->getJson($list.'?search=yok-boyle')->assertJsonCount(0, 'data');

        $this->patchJson($status, ['status' => 'rejected', 'reason' => 'Adres eksik.'])->assertOk();
        $this->getJson($list.'?status=rejected')
            ->assertJsonPath('data.0.review_note', 'Adres eksik.')
            ->assertJsonPath('data.0.reviewed_by', 'Denetçi');

        // Yanlışlıkla reddedilen başvuru onaylanabilir.
        $this->patchJson($status, ['status' => 'active'])->assertOk();
        $this->getJson($list.'?status=approved')->assertJsonCount(1, 'data')->assertJsonPath('data.0.review_note', null);
    }

    public function test_the_demo_command_adds_sample_applications_once(): void
    {
        $this->artisan('park:demo-applications')->assertFailed();

        $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('Demo'), ['email' => 'yonetici@demo.test', 'password' => 'Demo-Parola-1']);
        $this->artisan('park:demo-applications')->assertSuccessful();
        $this->artisan('park:demo-applications')->assertSuccessful();

        $this->assertSame(3, Business::where('status', BusinessStatus::Pending->value)->count());
        $this->assertTrue(Hash::check('Demo-Parola-1', User::where('email', 'marina@demo.test')->value('password')));
    }

    public function test_company_details_are_validated(): void
    {
        $this->postJson(self::URL, [])->assertStatus(422)->assertJsonValidationErrors([
            'name', 'company_type', 'tax_office', 'tax_number', 'phone', 'email', 'city', 'district', 'address', 'password',
        ]);

        $this->postJson(self::URL, $this->payload(['tax_number' => '12345678901', 'phone' => '123', 'city' => 'Atlantis']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tax_number', 'phone', 'city']);

        // Şahıs işletmesi kimlik numarasıyla başvurabilir.
        $this->postJson(self::URL, $this->payload(['company_type' => 'sole', 'tax_number' => '12345678901']))->assertCreated();

        $this->postJson(self::URL, $this->payload(['company_type' => 'sole', 'tax_number' => '12345678901', 'email' => 'b@ornek.test']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tax_number' => 'Bu vergi numarasıyla daha önce başvuru yapılmış.']);
    }
}
