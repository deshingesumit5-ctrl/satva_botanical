<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Department;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StateMaster;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\SupplierAddress;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Models\WarehouseLocationStructureDetail;
use App\Services\EligibilityService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MastersEnhancementsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionService::ensurePermissionsExist();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_modal_lightweight_layout_and_no_loading_buffer(): void
    {
        $res = $this->withHeaders(['X-Sattva-Modal' => '1'])
            ->get(route('masters.warehouses.create'));

        $res->assertStatus(200);
        $res->assertSee('class="main-content"', false);
        $res->assertDontSee('class="desktop-nav"', false);

        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertStringNotContainsString('Loading form...', $appJs);
        $this->assertStringContainsString('X-Sattva-Modal', $appJs);
        $this->assertStringContainsString("width = 'max-content'", $appJs);
    }

    public function test_location_structure_two_part_layout_and_uom_black_text(): void
    {
        $lsRes = $this->get(route('masters.location-structures.create'));
        $lsRes->assertStatus(200);
        $lsRes->assertSee('Storage Hierarchy Configuration Levels');
        $lsRes->assertSee('Location Type');
        $lsRes->assertSee('Parent Level');
        $lsRes->assertSee('Children / Parent');
        $lsRes->assertSee('Expected / Sample');
        $lsRes->assertDontSee('<th width="16%">Location Type *</th>', false);

        $uomRes = $this->get(route('masters.uoms.index'));
        $uomRes->assertStatus(200);
        $formsCss = file_get_contents(public_path('css/forms.css'));
        $this->assertStringContainsString(':not(.text-dark):not(.fw-semibold)', $formsCss);
    }

    public function test_bulk_location_master_edit_and_update_preview_and_completed_logs(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-TST-' . uniqid(),
            'name' => 'Bulk Edit Test WH ' . uniqid(),
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $ltRack = LocationType::create([
            'code' => 'LT-' . uniqid(),
            'name' => 'Test Rack ' . uniqid(),
            'hierarchy_sequence' => 1,
            'can_have_children' => false,
            'allow_inventory_storage' => true,
            'default_numbering_prefix' => 'R',
            'default_digits' => 2,
            'default_numbering_format' => 'NUMERIC_PADDED',
            'status' => 'Active',
        ]);

        $structure = WarehouseLocationStructure::create([
            'configuration_code' => 'LSC-TST-' . uniqid(),
            'configuration_name' => 'Test Structure ' . uniqid(),
            'warehouse_id' => $wh->id,
            'version_number' => 1,
            'status' => WarehouseLocationStructure::STATUS_ACTIVE,
            'total_levels' => 1,
            'expected_location_count' => 2,
            'effective_from' => now()->toDateString(),
        ]);

        WarehouseLocationStructureDetail::create([
            'structure_id' => $structure->id,
            'hierarchy_sequence' => 1,
            'location_type_id' => $ltRack->id,
            'parent_location_type_id' => null,
            'number_of_children' => 2,
            'location_code_prefix' => 'R',
            'starting_number' => 1,
            'number_of_digits' => 2,
            'numbering_format' => 'NUMERIC_PADDED',
            'separator' => '-',
            'allow_inventory_storage' => true,
            'expected_count' => 2,
        ]);

        $previewLog = LocationGenerationLog::create([
            'generation_code' => LocationGenerationLog::generateNextCode(),
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'configuration_version' => 1,
            'generation_type' => 'Incremental',
            'generation_scope' => 'Selected Parent',
            'target_location_type_id' => $ltRack->id,
            'additional_count' => 2,
            'expected_count' => 2,
            'generated_count' => 0,
            'failed_count' => 0,
            'level_progress_json' => [],
            'status' => 'Preview',
            'remarks' => 'Initial preview note',
            'generated_by' => $this->admin->id,
        ]);

        $indexRes = $this->get(route('masters.bulk-locations.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee(route('masters.bulk-locations.edit', $previewLog), false);
        $indexRes->assertSee('bi-pencil', false);

        $this->get(route('masters.bulk-locations.edit', $previewLog))
            ->assertStatus(200)
            ->assertSee('Save Changes');

        $this->put(route('masters.bulk-locations.update', $previewLog), [
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Incremental',
            'generation_scope' => 'Full Configuration',
            'additional_count' => 4,
            'remarks' => 'Updated preview count',
            'action_mode' => 'preview',
        ])->assertRedirect(route('masters.bulk-locations.index'));

        $previewLog->refresh();
        $this->assertEquals(4, (int) $previewLog->expected_count);
        $this->assertEquals('Updated preview count', $previewLog->remarks);

        $completedLog = LocationGenerationLog::create([
            'generation_code' => LocationGenerationLog::generateNextCode(),
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'configuration_version' => 1,
            'generation_type' => 'Initial',
            'generation_scope' => 'Full Configuration',
            'expected_count' => 2,
            'generated_count' => 2,
            'failed_count' => 0,
            'level_progress_json' => [],
            'status' => 'Completed',
            'remarks' => 'Done',
            'generated_by' => $this->admin->id,
        ]);

        $this->get(route('masters.bulk-locations.edit', $completedLog))
            ->assertStatus(200)
            ->assertSee($structure->configuration_name)
            ->assertSee('Completed');

        $this->put(route('masters.bulk-locations.update', $completedLog), [
            'remarks' => 'Updated completed remarks',
        ])->assertRedirect(route('masters.bulk-locations.index'));

        $this->assertEquals('Updated completed remarks', $completedLog->fresh()->remarks);
    }

    public function test_category_applicability_flags_enforced_downstream_across_modules(): void
    {
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();

        $catBlocked = MaterialCategory::create([
            'name' => 'Locked Flags Category ' . uniqid(),
            'code' => 'LFC-' . uniqid(),
            'purchase_applicable' => false,
            'production_consumption_applicable' => false,
            'production_output_applicable' => false,
            'inventory_applicable' => false,
            'sales_applicable' => false,
            'qc_applicable' => false,
            'status' => 'Active',
        ]);

        $mat = Material::create([
            'material_code' => 'MAT-LFC-' . uniqid(),
            'name' => 'Locked Material ' . uniqid(),
            'material_category' => 'Raw',
            'category_id' => $catBlocked->id,
            'material_type' => 'Solid',
            'base_uom_id' => $kg->id,
            // Intentionally set DB defaults to 1 to ensure Category flags still govern downstream
            'purchase_applicable' => true,
            'production_consumption_applicable' => true,
            'production_output_applicable' => true,
            'inventory_applicable' => true,
            'sales_applicable' => true,
            'reusable_recoverable' => false,
            'qc_required' => true,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $elig = app(EligibilityService::class);
        $this->assertFalse($elig->canPurchase($mat));
        $this->assertFalse($elig->canConsume($mat));
        $this->assertFalse($elig->canOutput($mat));
        $this->assertFalse($elig->isInventoryItem($mat));
        $this->assertFalse($elig->canSell($mat));
        $this->assertFalse($elig->qcApplicable($mat));
        $this->assertFalse($elig->qcRequiredForMaterial($mat));

        $sup = Supplier::firstOrFail();
        $wh = Warehouse::where('status', 'Active')->firstOrFail();
        $dept = Department::where('status', 'Active')->firstOrFail();

        // Direct non-PO GRN rejects non-purchasable material
        $this->postJson(route('purchase.grn.store'), [
            'supplier_id' => $sup->id,
            'warehouse_id' => $wh->id,
            'items' => [
                ['material_id' => $mat->id, 'received_qty' => '5', 'uom_id' => $kg->id],
            ],
        ])->assertStatus(422);

        // PR rejects non-purchasable material
        $this->postJson(route('purchase.requisitions.store'), [
            'department_id' => $dept->id,
            'required_by_date' => now()->addDays(2)->toDateString(),
            'items' => [
                ['material_id' => $mat->id, 'quantity' => '5', 'uom_id' => $kg->id],
            ],
        ])->assertStatus(422);

        // Non-inventory lot blocked from Transfer & Adjustment
        $lot = StockLot::create([
            'lot_number' => 'LOT-NI-' . uniqid(),
            'material_id' => $mat->id,
            'warehouse_id' => $wh->id,
            'received_qty' => 10,
            'available_qty' => 10,
            'qc_status' => 'Released',
            'status' => 'Active',
        ]);

        $this->postJson(route('inventory.transfers.store'), [
            'stock_lot_id' => $lot->id,
            'to_warehouse_id' => $wh->id,
            'quantity' => 2,
        ])->assertStatus(422);

        $this->postJson(route('inventory.adjustments.store'), [
            'stock_lot_id' => $lot->id,
            'adjustment_type' => 'Add',
            'quantity' => 2,
            'reason' => 'Test blocked non-inventory',
        ])->assertStatus(422);

        $batch = Batch::first();
        if ($batch) {
            $this->postJson(route('inventory.recovery.store'), [
                'source_batch_id' => $batch->id,
                'material_id' => $mat->id,
                'generated_qty' => 5,
                'warehouse_id' => $wh->id,
                'recovery_date' => now()->toDateString(),
            ])->assertStatus(422);
        }
    }

    public function test_material_gst_dropdown_and_initial_stock_qty_save_and_pr_available_stock_and_order(): void
    {
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();
        $dept = Department::where('status', 'Active')->firstOrFail();
        $catPurchInv = MaterialCategory::create([
            'name' => 'Purch & Inv Spec ' . uniqid(),
            'code' => 'PIS-' . uniqid(),
            'purchase_applicable' => true,
            'production_consumption_applicable' => true,
            'production_output_applicable' => false,
            'inventory_applicable' => true,
            'sales_applicable' => false,
            'qc_applicable' => false,
            'status' => 'Active',
        ]);

        $createView = $this->get(route('masters.materials.create'));
        $createView->assertStatus(200);
        $createView->assertSee('id="matGstRateInput"', false);
        $createView->assertSee('>10%</option>', false);
        $createView->assertSee('>18%</option>', false);
        $createView->assertSee('id="matInitStockQtyInput"', false);

        // Save Finalized Material with gst_rate=10 and only initial_stock_quantity=75 (no manual rows)
        Warehouse::where('status', 'Active')->where('detailed_location_tracking', false)->first()
            ?? Warehouse::create([
                'code' => 'WH-STD-' . uniqid(),
                'name' => 'Standard Opening WH',
                'type' => 'Raw Material',
                'detailed_location_tracking' => false,
                'is_default' => true,
                'status' => 'Active',
            ]);

        $matName = 'Ashwagandha Root Spec ' . uniqid();
        $this->post(route('masters.materials.store'), [
            'save_action' => 'finalize',
            'material_code' => 'ASH-' . uniqid(),
            'name' => $matName,
            'category_id' => $catPurchInv->id,
            'material_type' => 'Solid',
            'base_uom_id' => $kg->id,
            'purchase_applicable' => '1',
            'inventory_applicable' => '1',
            'gst_applicable' => '1',
            'gst_rate' => '10',
            'initial_stock_available' => '1',
            'initial_stock_quantity' => '75',
            'initial_stock_date' => now()->toDateString(),
        ])->assertRedirect(route('masters.materials.index'));

        $mat = Material::where('name', $matName)->firstOrFail();
        $this->assertEquals(10.0, (float) $mat->gst_rate);
        $this->assertTrue((bool) $mat->initial_stock_posted);
        $this->assertEquals(75.0, (float) StockLot::where('material_id', $mat->id)->sum('available_qty'));

        $prCreateRes = $this->get(route('purchase.requisitions.create'));
        $prCreateRes->assertStatus(200);
        $prCreateRes->assertSee('Available Stock Now');
        $prCreateRes->assertSee('Qty to Order');
        $prCreateRes->assertSee('data-available-stock="75"', false);

        $this->post(route('purchase.requisitions.store'), [
            'department_id' => $dept->id,
            'required_by_date' => now()->addDays(4)->toDateString(),
            'priority' => 'High',
            'items' => [
                [
                    'material_id' => $mat->id,
                    'available_stock' => '75',
                    'quantity' => '25',
                    'uom_id' => $kg->id,
                ],
            ],
        ])->assertRedirect();

        $pr = PurchaseRequisition::latest('id')->firstOrFail();
        $item = PurchaseRequisitionItem::where('purchase_requisition_id', $pr->id)
            ->where('material_id', $mat->id)
            ->firstOrFail();
        $this->assertEquals(75.0, (float) $item->available_stock);
        $this->assertEquals(25.0, (float) $item->required_qty);

        $this->get(route('purchase.requisitions.show', $pr->id))
            ->assertStatus(200)
            ->assertSee('Available Stock Now')
            ->assertSee('Qty to Order')
            ->assertSee('75')
            ->assertSee('25');
    }

    public function test_supplier_state_code_auto_population_and_save(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $dl = StateMaster::where('gst_state_code', '07')->firstOrFail();
        $mat = Material::where('status', 'Active')->firstOrFail();

        $formRes = $this->get(route('masters.suppliers.create'));
        $formRes->assertStatus(200);
        $formRes->assertSee('id="regAddrStateCode_create"', false);
        $formRes->assertSee('id="commAddrStateCode_create"', false);
        $formRes->assertSee('name="registered_address[state_code]"', false);
        $formRes->assertSee('data-code="27"', false);

        $supName = 'Sahyadri Herbs Supplier ' . uniqid();
        $this->post(route('masters.suppliers.store'), [
            'has_supplier_form' => '1',
            'name' => $supName,
            'contact_person' => 'Ramesh Kulkarni',
            'mobile' => '9876543210',
            'state_id' => $mh->id,
            'registered_address' => [
                'address_line_1' => 'Plot 42, MIDC Satara',
                'city' => 'Satara',
                'pincode' => '415004',
                'country' => 'India',
            ],
            'communication_address' => [
                'same_as_registered' => '0',
                'address_line_1' => '18 Okhla Phase 2',
                'city' => 'New Delhi',
                'state_id' => $dl->id,
                'pincode' => '110020',
                'country' => 'India',
            ],
            'products' => ['material:' . $mat->id],
            'status' => 'Active',
        ])->assertRedirect(route('masters.suppliers.index'));

        $supplier = Supplier::where('name', $supName)->firstOrFail();
        $reg = SupplierAddress::where('supplier_id', $supplier->id)->where('address_type', 'Registered')->firstOrFail();
        $comm = SupplierAddress::where('supplier_id', $supplier->id)->where('address_type', 'Communication')->firstOrFail();

        $this->assertEquals('27', $reg->state_code);
        $this->assertEquals('07', $comm->state_code);

        $this->get(route('masters.suppliers.edit', $supplier))
            ->assertStatus(200)
            ->assertSee('value="27"', false)
            ->assertSee('value="07"', false);
    }

    public function test_all_masters_red_asterisks_and_title_case_labels(): void
    {
        $deptRes = $this->get(route('masters.departments.index'));
        $deptRes->assertStatus(200);
        $deptRes->assertSee('<label class="form-label small fw-semibold required">Code</label>', false);
        $deptRes->assertSee('<label class="form-label small fw-semibold required">Department Name</label>', false);
        $deptRes->assertDontSee('Department Name *</label>', false);
        $deptRes->assertDontSee('Code *</label>', false);

        $catRes = $this->get(route('masters.categories.index'));
        $catRes->assertStatus(200);
        $catRes->assertSee('<label class="form-label required">Category Name</label>', false);
        $catRes->assertDontSee('CATEGORY NAME *', false);
        $catRes->assertDontSee('>DISPLAY ORDER<', false);

        $formsCss = file_get_contents(public_path('css/forms.css'));
        $this->assertStringContainsString('text-transform: none !important;', $formsCss);
        $this->assertStringContainsString('color: #dc2626 !important;', $formsCss);
    }
}
