<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class BenchCommandTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    public function test_it_measures_the_main_screens_and_leaves_no_token_behind(): void
    {
        $this->setUpOperationsWorld();
        $this->admin->forceFill(['activated_at' => now()])->save();

        $tokensBefore = DB::table('personal_access_tokens')->count();

        $this->artisan('park:bench', ['--runs' => 2, '--email' => $this->admin->email])
            ->expectsOutputToContain('Ölçüm tamamlandı')
            ->assertSuccessful();

        $this->assertSame($tokensBefore, DB::table('personal_access_tokens')->count(), 'Ölçüm belirteci silinmeli.');
    }

    public function test_it_explains_what_is_missing_when_there_is_no_admin(): void
    {
        $this->artisan('park:bench', ['--runs' => 2])
            ->expectsOutputToContain('işletme yöneticisi bulunamadı')
            ->assertFailed();
    }
}
