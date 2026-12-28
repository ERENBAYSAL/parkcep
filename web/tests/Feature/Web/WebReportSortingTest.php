<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebReportSortingTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_report_table_headers_are_sortable_buttons(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/reports')
            ->assertOk()
            ->assertSee('sortBy(c)', false)
            ->assertSee('sortedRows()', false)
            ->assertSee('aria-sort', false);
    }
}
