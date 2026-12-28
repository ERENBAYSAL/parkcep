<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class AuditLogViewerTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    /** Denetim kaydi, o an giris yapmis kullanici adina yazilir. */
    private function log(string $action, $actor, ?int $businessId = null, array $meta = []): void
    {
        Sanctum::actingAs($actor);

        AuditLog::record($action, $this->lot, $meta, $businessId ?? $this->business->id);
    }

    public function test_the_admin_sees_only_their_own_business_logs(): void
    {
        $other = $this->makeBusiness('B');
        $otherAdmin = $this->makeUser(UserRole::BusinessAdmin, $other);

        $this->log('test.alpha', $this->admin, null, ['note' => 'kendi kaydim']);
        $this->log('test.beta', $otherAdmin, $other->id);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/audit-logs')->assertOk();
        $actions = collect($response->json('data'))->pluck('action');

        $this->assertTrue($actions->contains('test.alpha'));
        $this->assertFalse($actions->contains('test.beta'));
        $this->assertSame(
            AuditLog::withoutGlobalScopes()->where('business_id', $this->business->id)->count(),
            $response->json('meta.total')
        );

        $first = collect($response->json('data'))->firstWhere('action', 'test.alpha');
        $this->assertSame($this->admin->name, $first['user']['name']);
        $this->assertSame('ParkingLot', $first['subject']['type']);
        $this->assertSame($this->lot->id, $first['subject']['id']);
        $this->assertSame('kendi kaydim', $first['metadata']['note']);

        // Diger isletmenin yoneticisi yalnizca kendisininkini gorur.
        Sanctum::actingAs($otherAdmin);
        $mine = collect($this->getJson('/api/v1/audit-logs')->assertOk()->json('data'))->pluck('action');
        $this->assertTrue($mine->contains('test.beta'));
        $this->assertFalse($mine->contains('test.alpha'));
    }

    public function test_filters_narrow_the_list(): void
    {
        $other = $this->makeUser(UserRole::BusinessAdmin, $this->business);

        $this->log('test.alpha', $this->admin);
        $this->log('test.gamma', $other);

        Sanctum::actingAs($this->admin);

        $byAction = $this->getJson('/api/v1/audit-logs?action=test.gamma')->assertOk();
        $this->assertSame(['test.gamma'], collect($byAction->json('data'))->pluck('action')->all());

        $byUser = $this->getJson('/api/v1/audit-logs?user_id='.$other->id)->assertOk();
        $this->assertSame(['test.gamma'], collect($byUser->json('data'))->pluck('action')->all());

        $tomorrow = now('Europe/Istanbul')->addDay()->format('Y-m-d');
        $yesterday = now('Europe/Istanbul')->subDay()->format('Y-m-d');

        $this->getJson("/api/v1/audit-logs?date_from={$tomorrow}")->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertGreaterThan(0, $this->getJson("/api/v1/audit-logs?date_from={$yesterday}&date_to={$tomorrow}")->json('meta.total'));

        $this->getJson('/api/v1/audit-logs?date_from=bugun')->assertStatus(422)->assertJsonValidationErrors('date_from');
        $this->getJson("/api/v1/audit-logs?date_from={$tomorrow}&date_to={$yesterday}")->assertStatus(422)->assertJsonValidationErrors('date_to');
    }

    public function test_the_list_is_paginated_newest_first(): void
    {
        Sanctum::actingAs($this->admin);

        for ($i = 1; $i <= 55; $i++) {
            AuditLog::record('test.bulk', $this->lot, ['n' => $i], $this->business->id);
        }

        $total = AuditLog::withoutGlobalScopes()->where('business_id', $this->business->id)->count();

        $first = $this->getJson('/api/v1/audit-logs')->assertOk()->assertJsonPath('meta.per_page', 50)->assertJsonPath('meta.total', $total);
        $this->assertCount(50, $first->json('data'));
        $this->assertSame(55, $first->json('data.0.metadata.n'));

        $second = $this->getJson('/api/v1/audit-logs?page=2')->assertOk();
        $this->assertCount($total - 50, $second->json('data'));
    }

    public function test_the_filter_lists_show_actions_and_users_of_the_business(): void
    {
        $this->log('test.alpha', $this->admin);
        $this->log('test.alpha', $this->admin);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/audit-logs/filters')->assertOk();

        $this->assertSame(1, collect($response->json('actions'))->filter(fn ($a) => $a === 'test.alpha')->count());
        $this->assertTrue(collect($response->json('users'))->pluck('id')->contains($this->admin->id));
    }

    public function test_only_the_business_admin_can_read_the_logs(): void
    {
        foreach (['/api/v1/audit-logs', '/api/v1/audit-logs/filters'] as $url) {
            foreach ([$this->gate, $this->makeUser(UserRole::Customer), $this->makeUser(UserRole::PlatformAdmin)] as $denied) {
                Sanctum::actingAs($denied);
                $this->getJson($url)->assertStatus(403);
            }
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/audit-logs')->assertStatus(401);
    }
}
