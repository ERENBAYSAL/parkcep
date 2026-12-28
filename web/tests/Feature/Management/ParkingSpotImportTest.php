<?php

namespace Tests\Feature\Management;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\ParkingSpot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class ParkingSpotImportTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function url(): string
    {
        return "/api/v1/parking-lots/{$this->lot->id}/spots/import";
    }

    private function spotCount(array $codes): int
    {
        return ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $this->lot->id)->whereIn('code', $codes)->count();
    }

    public function test_the_admin_imports_spots_with_and_without_plan_positions(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), ['csv' => "code,grid_row,grid_col\nn01,9,9\nN02,9,10\nN03,,\n"])
            ->assertCreated()
            ->assertJsonPath('data.created', 3);

        $this->assertSame(3, $this->spotCount(['N01', 'N02', 'N03']));

        $placed = ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $this->lot->id)->where('code', 'N01')->firstOrFail();
        $loose = ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $this->lot->id)->where('code', 'N03')->firstOrFail();

        $this->assertSame([9, 9], [$placed->grid_row, $placed->grid_col]);
        $this->assertNull($loose->grid_row);
        $this->assertSame('available', $placed->status->value);
        $this->assertSame($this->business->id, $placed->business_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'spots.imported']);
    }

    public function test_semicolons_a_bom_and_turkish_headers_are_understood(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), ['csv' => "\xEF\xBB\xBFkod;satır;sütun\r\nS01;9;1\r\nS02;9;2\r\n"])
            ->assertCreated()
            ->assertJsonPath('data.created', 2);

        $this->assertSame(2, $this->spotCount(['S01', 'S02']));
    }

    public function test_a_dry_run_validates_without_creating_anything(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), ['csv' => "code\nD01\nD02\n", 'dry_run' => true])
            ->assertOk()
            ->assertJsonPath('data.valid', 2)
            ->assertJsonPath('data.dry_run', true);

        $this->assertSame(0, $this->spotCount(['D01', 'D02']));
    }

    public function test_one_bad_row_blocks_the_whole_file_and_every_problem_is_listed(): void
    {
        Sanctum::actingAs($this->admin);

        // Plandaki mevcut bir konum: (7, 7)
        $this->postJson("/api/v1/parking-lots/{$this->lot->id}/spots", ['code' => 'P77', 'grid_row' => 7, 'grid_col' => 7])->assertCreated();

        $csv = implode("\n", [
            'code,grid_row,grid_col',
            'X1,1,1',                     // 2: geçerli
            'bad code!,2,2',              // 3: geçersiz kod
            'X1,3,3',                     // 4: dosyada tekrar
            $this->spotA->code.',4,4',    // 5: otoparkta var
            'X2,5,',                      // 6: yarım konum
            'X3,0,1',                     // 7: aralık dışı
            'X4,9,9',                     // 8: geçerli
            'X5,9,9',                     // 9: dosyada aynı konum
            'X6,7,7',                     // 10: mevcut konum
        ]);

        $response = $this->postJson($this->url(), ['csv' => $csv])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_invalid')
            ->assertJsonPath('problem_count', 7);

        $this->assertSame([3, 4, 5, 6, 7, 9, 10], collect($response->json('problems'))->pluck('line')->sort()->values()->all());

        // Hepsi ya da hiçbiri: geçerli satırlar bile eklenmedi.
        $this->assertSame(0, $this->spotCount(['X1', 'X2', 'X3', 'X4', 'X5', 'X6']));
    }

    public function test_size_header_and_empty_file_rules(): void
    {
        Sanctum::actingAs($this->admin);

        $big = "code\n".implode("\n", array_map(fn ($i) => sprintf('R%03d', $i), range(1, 501)));

        $this->postJson($this->url(), ['csv' => $big])->assertStatus(422)->assertJsonPath('code', 'import_too_large');
        $this->assertSame(0, $this->spotCount(['R001']));

        $this->postJson($this->url(), ['csv' => "foo,bar\n1,2\n"])->assertStatus(422)->assertJsonPath('code', 'import_invalid');
        $this->postJson($this->url(), ['csv' => '   '])->assertStatus(422)->assertJsonValidationErrors('csv');
        $this->postJson($this->url(), [])->assertStatus(422)->assertJsonValidationErrors('csv');
    }

    public function test_only_people_who_may_edit_spots_in_this_business_can_import(): void
    {
        $csv = "code\nZ01\n";

        $editor = $this->makeUser(UserRole::Staff, $this->business);
        $editor->assignedParkingLots()->attach($this->lot->id);
        $editor->permissions()->create(['permission' => StaffPermission::EditSpots]);

        Sanctum::actingAs($editor);
        $this->postJson($this->url(), ['csv' => $csv])->assertCreated();

        Sanctum::actingAs($this->gate);
        $this->postJson($this->url(), ['csv' => "code\nZ02\n"])->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->postJson($this->url(), ['csv' => "code\nZ03\n"])->assertStatus(404);

        $this->assertSame(1, $this->spotCount(['Z01']));
        $this->assertSame(0, $this->spotCount(['Z02', 'Z03']));
    }
}
