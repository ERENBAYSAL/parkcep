<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebPlatformPagesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_platform_admin_gets_the_inbox_activity_and_a_richer_dashboard(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->actingAs($platform)->get('/platform/feedback')->assertOk()->assertSee('platformFeedback()', false);
        $this->actingAs($platform)->get('/platform/activity')->assertOk()->assertSee('platformActivity()', false);
        $this->actingAs($platform)->get('/platform/applications')->assertOk()->assertSee('applicationsPage()', false)->assertSee("feedbackBadge('platform-applications')", false);
        $this->actingAs($platform)->get('/platform/businesses')->assertOk()->assertSee('open-business-summary', false)->assertSee('businessSummary()', false);

        $this->actingAs($platform)->get('/dashboard')
            ->assertOk()
            ->assertSee('platformOverview()', false)
            ->assertSee('Dikkat gerektirenler')
            ->assertSee(route('platform.feedback'))
            ->assertSee(route('platform.activity'))
            ->assertSee("feedbackBadge('platform-feedback')", false)
            ->assertDontSee(route('feedback.index'));
    }

    public function test_everyone_else_gets_the_feedback_page_and_not_the_platform_pages(): void
    {
        $business = $this->makeBusiness('A');
        $users = [
            $this->makeUser(UserRole::BusinessAdmin, $business),
            $this->makeUser(UserRole::Staff, $business),
            $this->makeUser(UserRole::Customer),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get('/feedback')->assertOk()->assertSee('feedbackPage()', false);
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee(route('feedback.index'))->assertSee("feedbackBadge('feedback')", false);

            foreach (['/platform/applications', '/platform/feedback', '/platform/activity', '/platform/businesses'] as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }

        // Platform yoneticisi gonderen sayfasina girmez.
        $this->actingAs($this->makeUser(UserRole::PlatformAdmin))->get('/feedback')->assertStatus(403);

        auth()->logout();
        $this->get('/feedback')->assertRedirect('/login');
        $this->get('/platform/feedback')->assertRedirect('/login');
    }
}
