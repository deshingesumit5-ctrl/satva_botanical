<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\Plant;
use App\Models\Uom;
use App\Services\AuditService;
use App\Support\CodeGenerator;
use Illuminate\Http\Request;

class EquipmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Equipment::with(['capacityUom', 'plant', 'department']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                  ->orWhereLike('code', "%{$search}%")
                  ->orWhereLike('category', "%{$search}%")
                  ->orWhereLike('location', "%{$search}%")
                  ->orWhereLike('equipment_status', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'Maintenance') {
                $query->where(function ($q) {
                    $q->where('equipment_status', 'Under Maintenance')
                      ->orWhere('status', 'Maintenance');
                });
            } else {
                $query->where('status', $status);
            }
        }

        if ($equipStatus = $request->input('equipment_status')) {
            $query->where('equipment_status', $equipStatus);
        }

        $perPage = (int) $request->input('per_page', 10);
        $equipments = $query->latest()->paginate($perPage)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $uoms = $isFragment ? collect() : Uom::where('status', 'Active')->get();
        $plants = $isFragment ? collect() : Plant::where('status', 'Active')->get();
        $departments = $isFragment ? collect() : Department::where('status', 'Active')->get();

        return view('masters.equipments.index', compact('equipments', 'uoms', 'plants', 'departments'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateEquipment($request, null);

        if (empty($validated['code'])) {
            $validated['code'] = CodeGenerator::next(Equipment::class, 'code', 'EQ-');
        }

        $equipment = Equipment::create($validated);
        AuditService::log('masters', $equipment->code, 'create', null, $equipment->toArray(), 'Created equipment');

        return redirect()->route('masters.equipments.index')->with('success', "Equipment '{$equipment->name}' created successfully.");
    }

    public function edit(Equipment $equipment)
    {
        if (request()->wantsJson()) {
            return response()->json($equipment);
        }
        $uoms = Uom::where('status', 'Active')->get();
        $plants = Plant::where('status', 'Active')->get();
        $departments = Department::where('status', 'Active')->get();
        return view('masters.equipments.edit', compact('equipment', 'uoms', 'plants', 'departments'));
    }

    public function update(Request $request, Equipment $equipment)
    {
        $validated = $this->validateEquipment($request, $equipment);

        $old = $equipment->toArray();
        $equipment->update($validated);
        AuditService::log('masters', $equipment->code, 'update', $old, $equipment->toArray(), 'Updated equipment');

        return redirect()->route('masters.equipments.index')->with('success', "Equipment '{$equipment->name}' updated successfully.");
    }

    private function validateEquipment(Request $request, ?Equipment $existing): array
    {
        if ($request->has('equipment_type') && !$request->has('category')) {
            $request->merge(['category' => $request->equipment_type]);
        }
        if ($request->has('calibration_due_date') && !$request->has('next_calibration_date')) {
            $request->merge(['next_calibration_date' => $request->input('calibration_due_date') ?: null]);
        }
        if ($request->has('code')) {
            $request->merge(['code' => trim((string) $request->input('code')) ?: null]);
        }
        if (!$request->filled('equipment_status')) {
            if ($request->status === 'Maintenance') {
                $request->merge(['equipment_status' => 'Under Maintenance', 'status' => 'Active']);
            } else {
                $request->merge(['equipment_status' => $existing->equipment_status ?? 'Available']);
            }
        }

        $rules = [
            'name' => 'required|string|max:100',
            'category' => 'nullable|string|max:50',
            'capacity' => 'nullable|numeric|min:0',
            'capacity_uom' => 'nullable|string|max:50',
            'capacity_uom_id' => 'nullable|exists:uoms,id',
            'plant_id' => 'nullable|exists:plants,id',
            'department_id' => 'nullable|exists:departments,id',
            'location' => 'nullable|string|max:100',
            'equipment_status' => 'required|in:Available,Under Maintenance,Calibrating,In Use',
            'calibration_required' => 'boolean',
            'last_calibration_date' => 'nullable|date',
            'next_calibration_date' => 'nullable|date',
            'maintenance_due_date' => 'nullable|date',
            'remarks' => 'nullable|string',
            'status' => 'required|in:Active,Inactive',
        ];
        if ($existing === null) {
            $rules['code'] = 'nullable|string|max:30|unique:equipments,code';
        }

        $validated = $request->validate($rules);
        $validated['calibration_required'] = $request->boolean('calibration_required');

        $uomText = trim((string) ($validated['capacity_uom'] ?? ''));
        if ($uomText !== '' && empty($validated['capacity_uom_id'])) {
            $norm = mb_strtolower($uomText);
            $matchedId = Uom::whereRaw('LOWER(TRIM(uom_code)) = ? OR LOWER(TRIM(uom_name)) = ?', [$norm, $norm])->value('id');
            if ($matchedId) {
                $validated['capacity_uom_id'] = $matchedId;
            }
        } elseif (!empty($validated['capacity_uom_id']) && $uomText === '') {
            $validated['capacity_uom'] = Uom::where('id', $validated['capacity_uom_id'])->value('uom_code');
        }

        return $validated;
    }

    public function destroy(Equipment $equipment)
    {
        if ($equipment->recipeEquipments()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $equipment->toArray();
            $equipment->delete();
            AuditService::log('masters', $equipment->code, 'delete', $old, null, 'Deleted equipment');

            return redirect()->route('masters.equipments.index')->with('success', "Equipment deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Equipment $equipment)
    {
        $old = $equipment->status;
        $equipment->status = ($equipment->status === 'Active') ? 'Inactive' : 'Active';
        $equipment->save();

        AuditService::log('masters', $equipment->code, 'status_change', ['status' => $old], ['status' => $equipment->status], 'Toggled equipment status');

        return redirect()->back()->with('success', "Equipment '{$equipment->name}' status updated to {$equipment->status}.");
    }

    public function create()
    {
        return redirect()->back();
    }

    public function show(Equipment $equipment)
    {
        $equipment->load(['plant', 'department', 'capacityUom']);
        return view('masters.equipments.show', compact('equipment'));
    }
}
