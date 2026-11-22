<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Department;
use App\Models\Material;
use App\Models\Plant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use App\Services\ForeignKeyUsageService;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UomMasterSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::whereHas('role', fn($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_uom_seeder_populates_sample_units_idempotently_and_preserves_process_units(): void
    {
        $countBefore = Uom::count();
        (new UomSeeder())->run();
        $this->assertEquals($countBefore, Uom::count(), 'Running UomSeeder twice should not create duplicates.');

        $expectedCodes = ['KG', 'GM', 'MT', 'MG', 'LTR', 'ML', 'NOS', 'PCS', 'BAG', 'DRM', 'MIN', 'HR', 'SEC', '°C', 'mmHg', 'BAR', 'MTR', 'MM'];
        foreach ($expectedCodes as $code) {
            $this->assertTrue(
                Uom::whereRaw('LOWER(uom_code) = ?', [mb_strtolower($code)])->exists(),
                "Expected UOM code '{$code}' to exist."
            );
        }

        foreach (['PH', 'PCT', 'BRIX', 'RPM'] as $procCode) {
            $u = Uom::where('uom_code', $procCode)->first();
            if ($u) {
                $this->assertEquals('Other', $u->uom_type);
                $this->assertFalse((bool) $u->is_stock_unit);
            }
        }
    }

    public function test_uom_crud_auto_stock_flag_case_insensitive_uniqueness_and_no_conversion_fields(): void
    {
        $indexRes = $this->get(route('masters.uoms.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee('UOM Type');
        $indexRes->assertSee('Decimal Precision');
        $indexRes->assertDontSee('Base UOM');
        $indexRes->assertDontSee('Conversion Factor');

        $createRes = $this->get(route('masters.uoms.create'));
        $createRes->assertStatus(200);
        $createRes->assertDontSee('base_uom_id');
        $createRes->assertDontSee('conversion_factor');

        // Create Stock UOM (Length => is_stock_unit = true)
        $res1 = $this->post(route('masters.uoms.store'), [
            'uom_name'          => '  Centimeter Test  ',
            'uom_code'          => '  CMT  ',
            'uom_type'          => 'Length',
            'decimal_precision' => 2,
            'description'       => 'Metric centimeter',
            'status'            => 'Active',
        ]);
        $res1->assertRedirect(route('masters.uoms.index'));

        $cmt = Uom::where('uom_code', 'CMT')->firstOrFail();
        $this->assertEquals('Centimeter Test', $cmt->uom_name);
        $this->assertEquals('Length', $cmt->uom_type);
        $this->assertTrue((bool) $cmt->is_stock_unit);

        // Create Process UOM (Temperature => is_stock_unit = false)
        $res2 = $this->post(route('masters.uoms.store'), [
            'uom_name'          => 'Kelvin Test',
            'uom_code'          => 'KTST',
            'uom_type'          => 'Temperature',
            'decimal_precision' => 1,
            'status'            => 'Active',
        ]);
        $res2->assertRedirect(route('masters.uoms.index'));
        $ktst = Uom::where('uom_code', 'KTST')->firstOrFail();
        $this->assertFalse((bool) $ktst->is_stock_unit);

        // Duplicate trimmed case-insensitive check
        $dupRes = $this->postJson(route('masters.uoms.store'), [
            'uom_name'          => 'centimeter test',
            'uom_code'          => 'cmt',
            'uom_type'          => 'Length',
            'decimal_precision' => 2,
            'status'            => 'Active',
        ]);
        $dupRes->assertStatus(422);
        $dupRes->assertJsonValidationErrors(['uom_name', 'uom_code']);

        // View JSON
        $showRes = $this->getJson(route('masters.uoms.show', $cmt));
        $showRes->assertStatus(200)
            ->assertJsonFragment([
                'uom_code' => 'CMT',
                'uom_type' => 'Length',
                'in_use'   => false,
            ]);

        // Filter & Search
        $filterRes = $this->get(route('masters.uoms.index', ['search' => 'CMT', 'uom_type' => 'Length', 'status' => 'Active']));
        $filterRes->assertStatus(200)->assertSee('Centimeter Test');

        // Unused UOM can be soft-deleted
        $delRes = $this->deleteJson(route('masters.uoms.destroy', $ktst));
        $delRes->assertStatus(200)->assertJsonFragment(['success' => true]);
        $this->assertSoftDeleted('uoms', ['id' => $ktst->id]);
    }

    public function test_used_uom_cannot_be_deleted_via_fk_usage_service(): void
    {
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();
        $fkUsage = app(ForeignKeyUsageService::class);
        $this->assertTrue($fkUsage->isInUse('uoms', $kg->id));

        $delRes = $this->deleteJson(route('masters.uoms.destroy', $kg));
        $delRes->assertStatus(422)->assertJsonFragment(['success' => false]);
        $this->assertNotSoftDeleted('uoms', ['id' => $kg->id]);
    }

    public function test_uom_dropdown_scoping_and_decimal_precision_rule(): void
    {
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();     // precision 3
        $nos = Uom::where('uom_code', 'NOS')->firstOrFail();   // precision 0
        $min = Uom::where('uom_code', 'MIN')->firstOrFail();   // process unit

        // Material create page: shows active stock KG - Kilogram, not process unit MIN
        $matCreate = $this->get(route('masters.materials.create'));
        $matCreate->assertStatus(200)
            ->assertSee('KG - Kilogram')
            ->assertDontSee('MIN - Minute');

        // Parameter page: lists all active UOMs including MIN
        $paramIdx = $this->get(route('masters.parameters.index'));
        $paramIdx->assertStatus(200)
            ->assertSee('KG - Kilogram')
            ->assertSee('MIN - Minute');

        // Reusable UomDecimalPrecision rule assertions
        $msg = null;
        $this->assertTrue(UomDecimalPrecision::check('12.125', $kg, function ($m) use (&$msg) {
            $msg = $m;
        }));
        $this->assertNull($msg);

        $this->assertFalse(UomDecimalPrecision::check('12.1255', $kg, function ($m) use (&$msg) {
            $msg = $m;
        }));
        $this->assertEquals('Quantity in KG allows up to 3 decimal places.', $msg);

        $msgZero = null;
        $this->assertFalse(UomDecimalPrecision::check('5.5', $nos, function ($m) use (&$msgZero) {
            $msgZero = $m;
        }));
        $this->assertEquals('Quantity in NOS allows up to 0 decimal places.', $msgZero);

        // Trailing zero tolerance on DB decimal strings ("5.000" is 0 decimals)
        $this->assertTrue(UomDecimalPrecision::check('5.000', $nos, function () {}));

        // Controller integration: PR rejects 4 decimals for KG and 1 decimal for NOS
        $dept = Department::firstOrFail();
        $mat = Material::firstOrFail();
        $prFail = $this->postJson(route('purchase.requisitions.store'), [
            'department_id'    => $dept->id,
            'required_by_date' => now()->addDays(5)->toDateString(),
            'priority'         => 'Medium',
            'items'            => [
                ['material_id' => $mat->id, 'quantity' => '10.1234', 'uom_id' => $kg->id],
            ],
        ]);
        $prFail->assertStatus(422);
        $this->assertStringContainsString('Quantity in KG allows up to 3 decimal places.', json_encode($prFail->json()));
    }
}
