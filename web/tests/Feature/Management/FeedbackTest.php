<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\FeedbackMessage;
use App\Models\FeedbackTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->platform = $this->makeUser(UserRole::PlatformAdmin);
    }

    private function send(User $user, array $extra = []): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/feedback', $extra + [
            'type' => 'problem',
            'subject' => 'Giris ekrani acilmiyor',
            'body' => 'Sabah giris yapmaya calistim ama sayfa bos geliyor.',
            'context' => '/gate',
        ]);
    }

    public function test_business_admins_staff_and_customers_can_send_feedback_and_see_only_their_own(): void
    {
        $business = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);
        $staff = $this->makeUser(UserRole::Staff, $business);
        $customer = $this->makeUser(UserRole::Customer);

        $ids = [];

        foreach ([$admin, $staff, $customer] as $user) {
            $ids[$user->id] = $this->send($user)
                ->assertCreated()
                ->assertJsonPath('data.status', 'new')
                ->assertJsonPath('data.type', 'problem')
                ->json('data.id');
        }

        $this->assertSame($business->id, FeedbackTicket::findOrFail($ids[$admin->id])->business_id);
        $this->assertNull(FeedbackTicket::findOrFail($ids[$customer->id])->business_id);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/feedback')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids[$staff->id]);
        $this->getJson("/api/v1/feedback/{$ids[$admin->id]}")->assertStatus(404);
        $this->postJson("/api/v1/feedback/{$ids[$admin->id]}/messages", ['body' => 'Baskasinin kaydi'])->assertStatus(404);

        $this->getJson("/api/v1/feedback/{$ids[$staff->id]}")
            ->assertOk()
            ->assertJsonPath('data.subject', 'Giris ekrani acilmiyor')
            ->assertJsonPath('messages.0.mine', true)
            ->assertJsonPath('messages.0.author', 'Siz');

        $this->assertDatabaseHas('audit_logs', ['action' => 'feedback.created']);
    }

    public function test_the_feedback_form_is_validated_and_the_platform_cannot_use_the_sender_endpoints(): void
    {
        $customer = $this->makeUser(UserRole::Customer);

        $this->send($customer, ['type' => 'rant'])->assertStatus(422)->assertJsonValidationErrors('type');
        $this->send($customer, ['subject' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('subject');
        $this->send($customer, ['body' => 'kisa'])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->send($customer, ['body' => str_repeat('x', 4001)])->assertStatus(422)->assertJsonValidationErrors('body');

        $this->assertDatabaseCount('feedback_tickets', 0);

        foreach (['/api/v1/feedback'] as $url) {
            Sanctum::actingAs($this->platform);
            $this->getJson($url)->assertStatus(403);
            $this->postJson($url, [])->assertStatus(403);
        }
    }

    public function test_the_platform_replies_and_the_sender_sees_it_but_never_the_internal_notes(): void
    {
        $customer = $this->makeUser(UserRole::Customer);
        $id = $this->send($customer)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->platform);

        // Ic not: gonderen goremez, okunmamis isareti olusmaz, durum degismez.
        $this->postJson("/api/v1/platform/feedback/{$id}/messages", ['body' => 'Ic not: tekrar uretilemedi', 'internal' => true])->assertCreated();
        $this->assertFalse(FeedbackTicket::findOrFail($id)->submitter_unread);
        $this->assertSame('new', FeedbackTicket::findOrFail($id)->status);

        // Genel yanit: durum "inceleniyor" olur ve gonderen icin okunmamis isareti dusulur.
        $this->postJson("/api/v1/platform/feedback/{$id}/messages", ['body' => 'Bildiriminiz icin tesekkurler, inceliyoruz.'])->assertCreated();
        $this->assertTrue(FeedbackTicket::findOrFail($id)->submitter_unread);
        $this->assertSame('in_progress', FeedbackTicket::findOrFail($id)->status);

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/feedback')->assertOk()->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.unread', true);

        $thread = $this->getJson("/api/v1/feedback/{$id}")->assertOk();
        $bodies = collect($thread->json('messages'))->pluck('body')->all();

        $this->assertCount(2, $bodies);
        $this->assertNotContains('Ic not: tekrar uretilemedi', $bodies);
        $this->assertSame('Destek ekibi', $thread->json('messages.1.author'));
        $this->assertStringNotContainsString($this->platform->name, $thread->getContent());

        // Okununca isaret kalkar.
        $this->getJson('/api/v1/feedback')->assertJsonPath('meta.unread', 0);

        // Platform ic notu da gorur.
        Sanctum::actingAs($this->platform);
        $this->getJson("/api/v1/platform/feedback/{$id}")->assertOk()->assertJsonCount(3, 'messages')->assertJsonPath('messages.0.internal', false)->assertJsonPath('messages.1.internal', true)->assertJsonPath('messages.2.internal', false);
    }

    public function test_the_platform_triages_with_status_priority_and_filters(): void
    {
        $business = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);
        $customer = $this->makeUser(UserRole::Customer);

        $first = $this->send($admin, ['type' => 'complaint', 'subject' => 'Rapor cok yavas'])->assertCreated()->json('data.id');
        $second = $this->send($customer, ['type' => 'suggestion', 'subject' => 'Karanlik tema onerisi'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->platform);

        $list = $this->getJson('/api/v1/platform/feedback')->assertOk()->assertJsonPath('counts.new', 2)->assertJsonPath('counts.open', 2);
        $this->assertCount(2, $list->json('data'));
        $this->assertSame('A', $list->json('data.1.business.name') ?? collect($list->json('data'))->firstWhere('id', $first)['business']['name']);

        $this->getJson('/api/v1/platform/feedback?type=suggestion')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
        $this->getJson('/api/v1/platform/feedback?q=yavas')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/v1/platform/feedback?status=bogus')->assertStatus(422);

        $this->patchJson("/api/v1/platform/feedback/{$first}", [])->assertStatus(422);
        $this->patchJson("/api/v1/platform/feedback/{$first}", ['status' => 'weird'])->assertStatus(422);

        $this->patchJson("/api/v1/platform/feedback/{$first}", ['status' => 'resolved', 'priority' => 'high'])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.priority', 'high');

        $this->assertNotNull(FeedbackTicket::findOrFail($first)->resolved_at);
        $this->getJson('/api/v1/platform/feedback?status=open')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/platform/feedback/summary')->assertOk()->assertJsonPath('open', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'feedback.updated']);

        // Cozuldu kayda gonderen yeniden yazarsa tekrar "yeni" olur.
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/feedback/{$first}/messages", ['body' => 'Sorun hala devam ediyor.'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'feedback_resolved');
        $this->assertSame('resolved', FeedbackTicket::findOrFail($first)->status);

        $this->postJson("/api/v1/feedback/{$first}/messages", ['body' => 'Sorun hala devam ediyor.', 'reopen' => true])->assertCreated();
        $this->assertSame('new', FeedbackTicket::findOrFail($first)->status);
        $this->assertNull(FeedbackTicket::findOrFail($first)->resolved_at);

        // Kapanan kayda yeni mesaj yazilamaz.
        Sanctum::actingAs($this->platform);
        $this->patchJson("/api/v1/platform/feedback/{$first}", ['status' => 'closed'])->assertOk();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/feedback/{$first}/messages", ['body' => 'Yine de yaziyorum.'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'feedback_closed');
    }

    public function test_feedback_messages_and_tickets_cannot_be_tampered_with(): void
    {
        $customer = $this->makeUser(UserRole::Customer);
        $id = $this->send($customer)->assertCreated()->json('data.id');

        $message = FeedbackMessage::where('ticket_id', $id)->firstOrFail();
        $ticket = FeedbackTicket::findOrFail($id);

        foreach ([
            function () use ($message) {
                $message->body = 'degistirildi';
                $message->save();
            },
            fn () => $message->delete(),
            fn () => $ticket->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Degistirilemez kayit degistirilebildi.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_only_the_platform_admin_can_read_the_inbox(): void
    {
        $business = $this->makeBusiness('A');
        $customer = $this->makeUser(UserRole::Customer);
        $id = $this->send($customer)->assertCreated()->json('data.id');

        foreach ([$this->makeUser(UserRole::BusinessAdmin, $business), $this->makeUser(UserRole::Staff, $business), $customer] as $denied) {
            Sanctum::actingAs($denied);

            $this->getJson('/api/v1/platform/feedback')->assertStatus(403);
            $this->getJson("/api/v1/platform/feedback/{$id}")->assertStatus(403);
            $this->patchJson("/api/v1/platform/feedback/{$id}", ['status' => 'closed'])->assertStatus(403);
            $this->postJson("/api/v1/platform/feedback/{$id}/messages", ['body' => 'Yetkisiz yanit'])->assertStatus(403);
        }
    }
}
