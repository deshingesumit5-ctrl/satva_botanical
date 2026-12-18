<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Plant;
use App\Models\StateMaster;
use App\Models\Warehouse;
use App\Models\WarehouseConfigurationHistory;
use App\Models\WarehouseLocationStructure;
use App\Models\WarehouseType;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WarehouseController extends Controller
{
    public function index(Request $request)
    {
        $query = Warehouse::with(['plant', 'warehouseType', 'state'])
            ->withCount('storageLocations');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('code', "%{$search}%")
                    ->orWhereLike('type', "%{$search}%")
                    ->orWhereLike('city', "%{$search}%")
                    ->orWhereHas('warehouseType', fn ($tq) => $tq->whereLike('name', "%{$search}%"))
                    ->orWhereHas('state', fn ($sq) => $sq->whereLike('state_name', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($typeId = $request->input('warehouse_type_id')) {
            $query->where('warehouse_type_id', $typeId);
        } elseif ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($stateId = $request->input('state_id')) {
            $query->where('state_id', $stateId);
        }

        if ($city = trim((string) $request->input('city'))) {
            $query->whereLike('city', "%{$city}%");
        }

        if ($request->filled('detailed_location_tracking')) {
            $query->where('detailed_location_tracking', $request->input('detailed_location_tracking') === '1');
        }

        if ($cfgStatus = $request->input('storage_configuration_status')) {
            $query->where('storage_configuration_status', $cfgStatus);
        }

        if ($request->filled('is_default')) {
            $query->where('is_default', $request->input('is_default') === '1');
        }

        $rawSort = (string) $request->input('sort', 'id');
        $sortDir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $directSorts = [
            'code',
            'name',
            'type',
            'city',
            'detailed_location_tracking',
            'storage_configuration_status',
            'is_default',
            'status',
            'created_at',
        ];

        if ($rawSort === 'state') {
            $query->leftJoin('state_master as sort_st', 'sort_st.id', '=', 'warehouses.state_id')
                ->select('warehouses.*')
                ->orderBy('sort_st.state_name', $sortDir)
                ->orderBy('warehouses.id', $sortDir);
        } else {
            $sortField = in_array($rawSort, $directSorts, true) ? $rawSort : 'id';
            $query->orderBy("warehouses.{$sortField}", $sortDir);
        }

        $perPage = max(5, min(100, (int) $request->input('per_page', 10)));
        $warehouses = $query->paginate($perPage)->withQueryString();

        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $plants = $isFragment ? collect() : Plant::where('status', 'Active')->orderBy('name')->get();
        $warehouseTypes = $isFragment ? collect() : WarehouseType::where('status', 'Active')->orderBy('name')->get();
        $states = $isFragment ? collect() : StateMaster::dropdownOptions();

        return view('masters.warehouses.index', compact('warehouses', 'plants', 'warehouseTypes', 'states'));
    }

    public function create()
    {
        $plants = Plant::where('status', 'Active')->orderBy('name')->get();
        $warehouseTypes = WarehouseType::where('status', 'Active')->orderBy('name')->get();
        $states = StateMaster::dropdownOptions();
        $suggestedCode = Warehouse::generateNextCode('General');
        $warehouse = new Warehouse([
            'code' => $suggestedCode,
            'country' => 'India',
            'status' => 'Active',
            'detailed_location_tracking' => false,
            'storage_configuration_status' => 'Not Configured',
            'is_default' => false,
        ]);

        return view('masters.warehouses.create', compact('warehouse', 'plants', 'warehouseTypes', 'states', 'suggestedCode'));
    }

    public function nextCode(Request $request)
    {
        $typeName = trim((string) $request->input('type', ''));
        if ($request->filled('warehouse_type_id')) {
            $wt = WarehouseType::find((int) $request->input('warehouse_type_id'));
            if ($wt) {
                $typeName = $wt->name;
            }
        }
        $typeName = $typeName !== '' ? $typeName : 'General';

        return response()->json([
            'code'   => Warehouse::generateNextCode($typeName),
            'prefix' => 'WH-' . Warehouse::codePrefixForType($typeName) . '-',
            'type'   => $typeName,
        ]);
    }

    public function store(Request $request)
    {
        $this->normalizeIncomingType($request);
        if (!$request->filled('address_line_1') && $request->filled('address')) {
            $request->merge(['address_line_1' => $request->input('address')]);
        }

        $validated = $request->validate([
            'code' => 'nullable|string|max:30|unique:warehouses,code',
            'name' => 'required|string|max:100',
            'warehouse_type_id' => 'nullable|exists:warehouse_types,id',
            'type' => 'required_without:warehouse_type_id|nullable|string|max:100',
            'description' => 'nullable|string',
            'plant_id' => 'nullable|exists:plants,id',
            'address' => 'nullable|string|max:500',
            'address_line_1' => 'required|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'country' => 'required|string|max:100',
            'state_id' => 'required|exists:state_master,id',
            'city' => 'required|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'contact_person' => 'nullable|string|max:100',
            'contact_number' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'storage_condition' => 'nullable|string|max:255',
            'detailed_location_tracking' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
            'remarks' => 'nullable|string',
            'status' => 'nullable|in:Active,Inactive',
        ]);

        [$typeId, $typeName] = $this->resolveWarehouseType(
            $validated['warehouse_type_id'] ?? null,
            $validated['type'] ?? null
        );

        if (!$typeId && !$typeName) {
            throw ValidationException::withMessages([
                'type' => ['Valid Warehouse Type is required.'],
            ]);
        }

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $code = Warehouse::generateNextCode($typeName);
        }

        $detailedTracking = $request->boolean('detailed_location_tracking');
        $isDefault = $request->boolean('is_default');
        $status = $validated['status'] ?? 'Active';
        if ($status !== 'Active') {
            $isDefault = false;
        }

        $warehouse = DB::transaction(function () use ($validated, $code, $typeId, $typeName, $detailedTracking, $isDefault, $status) {
            if ($isDefault) {
                $this->clearOtherDefaultWarehouses(null, 'New default warehouse created: ' . $code);
            }

            $addr1 = $validated['address_line_1'] ?? $validated['address'] ?? null;
            $addr2 = $validated['address_line_2'] ?? null;
            $fullAddr = $validated['address'] ?? trim(($addr1 ?? '') . ($addr2 ? ', ' . $addr2 : ''));

            $wh = Warehouse::create([
                'code' => $code,
                'name' => $validated['name'],
                'warehouse_type_id' => $typeId,
                'type' => $typeName,
                'description' => $validated['description'] ?? null,
                'plant_id' => $validated['plant_id'] ?? null,
                'address' => $fullAddr ?: null,
                'address_line_1' => $addr1,
                'address_line_2' => $addr2,
                'country' => $validated['country'] ?? 'India',
                'state_id' => $validated['state_id'] ?? null,
                'city' => $validated['city'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'contact_person' => $validated['contact_person'] ?? null,
                'contact_number' => $validated['contact_number'] ?? null,
                'email' => $validated['email'] ?? null,
                'storage_condition' => $validated['storage_condition'] ?? null,
                'detailed_location_tracking' => $detailedTracking,
                'storage_configuration_status' => 'Not Configured',
                'is_default' => $isDefault,
                'remarks' => $validated['remarks'] ?? null,
                'status' => $status,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->logConfigChange($wh->id, 'created', null, json_encode([
                'code' => $wh->code,
                'name' => $wh->name,
                'type' => $wh->type,
                'detailed_location_tracking' => $wh->detailed_location_tracking ? 'Yes' : 'No',
                'is_default' => $wh->is_default ? 'Yes' : 'No',
            ]), 'Warehouse created');

            AuditService::log('masters', $wh->code, 'create', null, $wh->toArray(), 'Created warehouse');

            return $wh;
        });

        $msg = "Warehouse '{$warehouse->name}' created successfully.";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.warehouses.index'),
            ]);
        }

        return redirect()->route('masters.warehouses.index')->with('success', $msg);
    }

    public function show(Warehouse $warehouse)
    {
        $warehouse->load(['plant', 'warehouseType', 'state', 'createdByUser', 'updatedByUser', 'configurationHistories.changedByUser']);
        $inventorySummary = $warehouse->inventorySummary();
        $draftReferences = $warehouse->getPendingDraftMaterialReferences();
        $locationCount = $warehouse->storageLocations()->count();
        $activeLocationCount = $warehouse->storageLocations()->where('status', 'Active')->count();

        $activeStructure = WarehouseLocationStructure::with(['activeDetails.locationType'])
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
            ->orderByRaw("CASE WHEN status = 'Active' THEN 0 ELSE 1 END")
            ->orderByDesc('version_number')
            ->first();

        $hierarchySummary = $activeStructure && $activeStructure->activeDetails->isNotEmpty()
            ? $activeStructure->activeDetails->sortBy('hierarchy_sequence')->map(fn ($d) => $d->locationType?->name ?? '-')->implode(' → ')
            : null;

        return view('masters.warehouses.show', compact(
            'warehouse',
            'inventorySummary',
            'draftReferences',
            'locationCount',
            'activeLocationCount',
            'activeStructure',
            'hierarchySummary'
        ));
    }

    public function edit(Warehouse $warehouse)
    {
        if (request()->wantsJson()) {
            return response()->json($warehouse);
        }

        $warehouse->load(['warehouseType', 'state', 'plant']);
        $plants = Plant::where('status', 'Active')->orderBy('name')->get();
        $warehouseTypes = WarehouseType::where(function ($q) use ($warehouse) {
            $q->where('status', 'Active');
            if ($warehouse->warehouse_type_id) {
                $q->orWhere('id', $warehouse->warehouse_type_id);
            }
        })->orderBy('name')->get();
        $states = StateMaster::dropdownOptions($warehouse->state_id);

        return view('masters.warehouses.edit', compact('warehouse', 'plants', 'warehouseTypes', 'states'));
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $this->normalizeIncomingType($request);
        if (!$request->filled('address_line_1') && $request->filled('address')) {
            $request->merge(['address_line_1' => $request->input('address')]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:30', Rule::unique('warehouses', 'code')->ignore($warehouse->id)],
            'name' => 'required|string|max:100',
            'warehouse_type_id' => 'nullable|exists:warehouse_types,id',
            'type' => 'required_without:warehouse_type_id|nullable|string|max:100',
            'description' => 'nullable|string',
            'plant_id' => 'nullable|exists:plants,id',
            'address' => 'nullable|string|max:500',
            'address_line_1' => 'required|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'country' => 'required|string|max:100',
            'state_id' => 'required|exists:state_master,id',
            'city' => 'required|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'contact_person' => 'nullable|string|max:100',
            'contact_number' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'storage_condition' => 'nullable|string|max:255',
            'detailed_location_tracking' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
            'remarks' => 'nullable|string',
            'status' => 'required|in:Active,Inactive',
            'code_change_reason' => 'nullable|string|max:255',
            'change_reason' => 'nullable|string|max:255',
        ]);

        // Restrict Warehouse Code modification once used in inventory transactions
        $newCode = isset($validated['code']) && trim($validated['code']) !== '' ? trim($validated['code']) : $warehouse->code;
        if ($newCode !== $warehouse->code && $warehouse->hasInventoryTransactions()) {
            throw ValidationException::withMessages([
                'code' => ['Warehouse Code cannot be modified after inventory transactions exist.'],
            ]);
        }

        [$typeId, $typeName] = $this->resolveWarehouseType(
            $validated['warehouse_type_id'] ?? null,
            $validated['type'] ?? null
        );
        if (!$typeId && !$typeName) {
            throw ValidationException::withMessages([
                'type' => ['Valid Warehouse Type is required.'],
            ]);
        }

        // Preserve detailed_location_tracking if not submitted in backward-compatible forms
        $detailedTracking = $request->has('detailed_location_tracking')
            ? $request->boolean('detailed_location_tracking')
            : (bool) $warehouse->detailed_location_tracking;

        if ($warehouse->detailed_location_tracking && !$detailedTracking) {
            $blockers = $warehouse->detailedTrackingDisableBlockers();
            if (!empty($blockers)) {
                throw ValidationException::withMessages([
                    'detailed_location_tracking' => ['Detailed Location Tracking cannot be disabled: ' . implode(' ', $blockers)],
                ]);
            }
        }

        // Validate deactivation if status changed to Inactive via edit form
        $newStatus = $validated['status'];
        $draftWarnings = collect();
        if ($warehouse->status === 'Active' && $newStatus === 'Inactive') {
            $deactBlockers = $warehouse->deactivationBlockers();
            if (!empty($deactBlockers)) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot deactivate warehouse: ' . implode(' ', $deactBlockers)],
                ]);
            }
            $draftWarnings = $warehouse->getPendingDraftMaterialReferences();
        }

        $isDefault = $request->has('is_default')
            ? $request->boolean('is_default')
            : (bool) $warehouse->is_default;
        if ($newStatus !== 'Active') {
            $isDefault = false;
        }

        DB::transaction(function () use ($warehouse, $validated, $newCode, $typeId, $typeName, $detailedTracking, $isDefault, $newStatus) {
            $old = $warehouse->toArray();

            if ($isDefault && !$warehouse->is_default) {
                $this->clearOtherDefaultWarehouses($warehouse->id, 'Default warehouse switched to ' . $newCode);
            }

            $addr1 = array_key_exists('address_line_1', $validated) ? $validated['address_line_1'] : ($validated['address'] ?? $warehouse->address_line_1);
            $addr2 = array_key_exists('address_line_2', $validated) ? $validated['address_line_2'] : $warehouse->address_line_2;
            $fullAddr = $validated['address'] ?? (trim(($addr1 ?? '') . ($addr2 ? ', ' . $addr2 : '')) ?: $warehouse->address);

            $warehouse->update([
                'code' => $newCode,
                'name' => $validated['name'],
                'warehouse_type_id' => $typeId,
                'type' => $typeName,
                'description' => array_key_exists('description', $validated) ? $validated['description'] : $warehouse->description,
                'plant_id' => array_key_exists('plant_id', $validated) ? $validated['plant_id'] : $warehouse->plant_id,
                'address' => $fullAddr,
                'address_line_1' => $addr1,
                'address_line_2' => $addr2,
                'country' => $validated['country'] ?? $warehouse->country ?? 'India',
                'state_id' => array_key_exists('state_id', $validated) ? $validated['state_id'] : $warehouse->state_id,
                'city' => array_key_exists('city', $validated) ? $validated['city'] : $warehouse->city,
                'pincode' => array_key_exists('pincode', $validated) ? $validated['pincode'] : $warehouse->pincode,
                'contact_person' => array_key_exists('contact_person', $validated) ? $validated['contact_person'] : $warehouse->contact_person,
                'contact_number' => array_key_exists('contact_number', $validated) ? $validated['contact_number'] : $warehouse->contact_number,
                'email' => array_key_exists('email', $validated) ? $validated['email'] : $warehouse->email,
                'storage_condition' => array_key_exists('storage_condition', $validated) ? $validated['storage_condition'] : $warehouse->storage_condition,
                'detailed_location_tracking' => $detailedTracking,
                'is_default' => $isDefault,
                'remarks' => array_key_exists('remarks', $validated) ? $validated['remarks'] : $warehouse->remarks,
                'status' => $newStatus,
                'updated_by' => auth()->id(),
            ]);

            $reasonText = trim((string) ($validated['change_reason'] ?? $validated['code_change_reason'] ?? '')) ?: 'Warehouse updated';
            $trackedFields = ['code', 'name', 'type', 'detailed_location_tracking', 'is_default', 'status', 'state_id', 'city'];
            foreach ($trackedFields as $field) {
                $oldVal = $old[$field] ?? null;
                $newVal = $warehouse->{$field};
                if (in_array($field, ['detailed_location_tracking', 'is_default'], true)) {
                    $oldStr = $oldVal ? '1' : '0';
                    $newStr = $newVal ? '1' : '0';
                } else {
                    $oldStr = (string) $oldVal;
                    $newStr = (string) $newVal;
                }
                if ($oldStr !== $newStr) {
                    $this->logConfigChange($warehouse->id, $field, $oldStr, $newStr, $reasonText);
                }
            }

            AuditService::log('masters', $warehouse->code, 'update', $old, $warehouse->toArray(), 'Updated warehouse');
        });

        $msg = "Warehouse '{$warehouse->name}' updated successfully.";
        if ($draftWarnings->isNotEmpty()) {
            $codes = $draftWarnings->pluck('material_code')->implode(', ');
            $msg .= " Note: Draft Material(s) ({$codes}) provisionally reference this warehouse and will require revalidation before finalization.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.warehouses.index'),
            ]);
        }

        return redirect()->route('masters.warehouses.index')->with('success', $msg);
    }

    public function destroy(Warehouse $warehouse)
    {
        if ($warehouse->hasInventoryTransactions() || $warehouse->storageLocations()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $warehouse->toArray();
            $warehouse->delete();
            AuditService::log('masters', $warehouse->code, 'delete', $old, null, 'Deleted warehouse');

            return redirect()->route('masters.warehouses.index')->with('success', "Warehouse deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Warehouse $warehouse)
    {
        $old = $warehouse->status;
        $target = ($old === 'Active') ? 'Inactive' : 'Active';
        $draftWarnings = collect();

        if ($target === 'Inactive') {
            $blockers = $warehouse->deactivationBlockers();
            if (!empty($blockers)) {
                return redirect()->back()->with('error', 'Cannot deactivate warehouse: ' . implode(' ', $blockers));
            }
            $draftWarnings = $warehouse->getPendingDraftMaterialReferences();
            $warehouse->is_default = false;
        }

        $warehouse->status = $target;
        $warehouse->updated_by = auth()->id();
        $warehouse->save();

        $this->logConfigChange($warehouse->id, 'status', $old, $target, 'Status toggled');
        AuditService::log('masters', $warehouse->code, 'status_change', ['status' => $old], ['status' => $target], 'Toggled warehouse status');

        $msg = "Warehouse '{$warehouse->name}' status updated to {$target}.";
        if ($draftWarnings->isNotEmpty()) {
            $codes = $draftWarnings->pluck('material_code')->implode(', ');
            $msg .= " Warning: Provisional Draft Material(s) ({$codes}) reference this warehouse and must be updated before finalization.";
        }

        return redirect()->back()->with('success', $msg);
    }

    public function storeType(Request $request)
    {
        $validated = $request->validate([
            'code' => 'nullable|string|max:30|unique:warehouse_types,code',
            'name' => 'required|string|max:100|unique:warehouse_types,name',
            'description' => 'nullable|string|max:500',
        ]);

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $code = WarehouseType::generateNextCode();
        }

        $wt = WarehouseType::create([
            'code' => strtoupper($code),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'status' => 'Active',
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        AuditService::log('masters', $wt->code, 'create', null, $wt->toArray(), 'Created configurable warehouse type');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Warehouse Type '{$wt->name}' added.",
                'warehouse_type' => $wt,
            ]);
        }

        return redirect()->back()->with('success', "Warehouse Type '{$wt->name}' added successfully.");
    }

    private function normalizeIncomingType(Request $request): void
    {
        if ($request->has('warehouse_type') && !$request->has('type')) {
            $wt = $request->input('warehouse_type');
            if ($wt === 'Solvent / Flammable') {
                $wt = 'Solvent';
            }
            $request->merge(['type' => $wt]);
        }
    }

    private function resolveWarehouseType(?int $typeId, ?string $typeName): array
    {
        if ($typeId) {
            $wt = WarehouseType::find($typeId);
            if ($wt) {
                return [$wt->id, $wt->name];
            }
        }

        if ($typeName) {
            $trimmed = trim($typeName);
            $wt = WarehouseType::where('name', $trimmed)->first();
            if (!$wt) {
                // Create configurable entry dynamically if passed by API/legacy caller
                $wt = WarehouseType::create([
                    'code' => WarehouseType::generateNextCode(),
                    'name' => $trimmed,
                    'status' => 'Active',
                    'created_by' => auth()->id(),
                ]);
            }
            return [$wt->id, $wt->name];
        }

        return [null, null];
    }

    private function clearOtherDefaultWarehouses(?int $excludeId, string $reason): void
    {
        $others = Warehouse::where('is_default', true)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->get();

        foreach ($others as $other) {
            $other->is_default = false;
            $other->updated_by = auth()->id();
            $other->save();
            $this->logConfigChange($other->id, 'is_default', '1', '0', $reason);
        }
    }

    private function logConfigChange(int $warehouseId, string $field, ?string $oldValue, ?string $newValue, ?string $reason): void
    {
        WarehouseConfigurationHistory::create([
            'warehouse_id' => $warehouseId,
            'configuration_field' => $field,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'change_reason' => $reason,
            'changed_by' => auth()->id(),
            'changed_at' => now(),
        ]);
    }
}
