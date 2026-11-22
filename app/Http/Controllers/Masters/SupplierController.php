<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreSupplierRequest;
use App\Http\Requests\Masters\UpdateSupplierRequest;
use App\Models\Material;
use App\Models\Product;
use App\Models\StateMaster;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Services\AuditService;
use App\Services\GstRegistrationManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = Supplier::with(['stateMaster', 'defaultGstRegistration', 'items.material', 'items.product']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%")
                    ->orWhere('gstin', 'like', "%{$search}%")
                    ->orWhereHas('stateMaster', fn ($sq) => $sq->where('state_name', 'like', "%{$search}%")->orWhere('gst_state_code', 'like', "%{$search}%"))
                    ->orWhereHas('gstRegistrations', fn ($gq) => $gq->where('gstin', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $suppliers = $query->latest()->paginate($perPage)->withQueryString();

        return view('masters.suppliers.index', compact('suppliers'));
    }

    public function create()
    {
        $states = StateMaster::dropdownOptions(null, true);
        $materials = Material::where('status', 'Active')->orderBy('name')->get();
        $products = Product::where('status', 'Active')->orderBy('name')->get();

        return view('masters.suppliers.create', compact('states', 'materials', 'products'));
    }

    public function store(StoreSupplierRequest $request)
    {
        $validated = $request->validated();
        $selectedItems = $validated['products'] ?? [];
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : !empty($validated['gstin']);
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['products'], $validated['gst_registrations']);

        if (!empty($validated['state_id']) && empty($validated['state'])) {
            $validated['state'] = StateMaster::where('id', $validated['state_id'])->value('state_name');
        }
        $validated['gst_registered'] = $gstRegistered;

        if (empty($validated['code'])) {
            $validated['code'] = $this->generateNextSupplierCode();
        }
        $validated['opening_balance'] = isset($validated['opening_balance']) && $validated['opening_balance'] !== ''
            ? round((float) $validated['opening_balance'], 2)
            : 0.00;

        $supplier = DB::transaction(function () use ($validated, $selectedItems, $regRows, $gstRegistered, $legacyGstin) {
            $supplier = Supplier::create($validated);
            $this->syncSupplierItems($supplier, $selectedItems);
            GstRegistrationManager::sync(
                $supplier,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $supplier->state_id,
                $supplier->address
            );
            AuditService::log('masters', $supplier->code, 'create', null, $supplier->load(['items', 'gstRegistrations'])->toArray(), 'Created supplier');
            return $supplier;
        });

        return redirect()->route('masters.suppliers.index')->with('success', "Supplier '{$supplier->name}' created successfully.");
    }

    public function show(Supplier $supplier)
    {
        $supplier->load(['stateMaster', 'gstRegistrations.state', 'purchaseOrders', 'grns', 'items.material', 'items.product']);
        return view('masters.suppliers.show', compact('supplier'));
    }

    public function edit(Supplier $supplier)
    {
        $supplier->load(['items', 'stateMaster', 'gstRegistrations.state']);
        $states = StateMaster::dropdownOptions($supplier->state_id, true);
        $materials = Material::where('status', 'Active')->orderBy('name')->get();
        $products = Product::where('status', 'Active')->orderBy('name')->get();

        return view('masters.suppliers.edit', compact('supplier', 'states', 'materials', 'products'));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier)
    {
        $validated = $request->validated();
        $hasProducts = array_key_exists('products', $validated) || $request->boolean('has_supplier_form');
        $selectedItems = $validated['products'] ?? [];
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : (bool) $supplier->gst_registered;
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['products'], $validated['gst_registrations']);

        if (!empty($validated['state_id']) && empty($validated['state'])) {
            $validated['state'] = StateMaster::where('id', $validated['state_id'])->value('state_name');
        }

        if (array_key_exists('opening_balance', $validated)) {
            $validated['opening_balance'] = $validated['opening_balance'] !== null && $validated['opening_balance'] !== ''
                ? round((float) $validated['opening_balance'], 2)
                : 0.00;
        }

        DB::transaction(function () use ($supplier, $validated, $selectedItems, $hasProducts, $regRows, $gstRegistered, $legacyGstin) {
            $old = $supplier->load(['items', 'gstRegistrations'])->toArray();
            $supplier->update($validated);
            if ($hasProducts) {
                $this->syncSupplierItems($supplier, $selectedItems);
            }
            GstRegistrationManager::sync(
                $supplier,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $supplier->state_id,
                $supplier->address
            );
            AuditService::log('masters', $supplier->code, 'update', $old, $supplier->fresh(['items', 'gstRegistrations'])->toArray(), 'Updated supplier');
        });

        return redirect()->route('masters.suppliers.index')->with('success', "Supplier '{$supplier->name}' updated successfully.");
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchaseOrders()->exists() || $supplier->grns()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $supplier->toArray();
            $supplier->delete();
            AuditService::log('masters', $supplier->code, 'delete', $old, null, 'Deleted supplier');

            return redirect()->route('masters.suppliers.index')->with('success', "Supplier deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Supplier $supplier)
    {
        $old = $supplier->status;
        $supplier->status = ($supplier->status === 'Active') ? 'Inactive' : 'Active';
        $supplier->save();

        AuditService::log('masters', $supplier->code, 'status_change', ['status' => $old], ['status' => $supplier->status], 'Toggled supplier status');

        return redirect()->back()->with('success', "Supplier '{$supplier->name}' status updated to {$supplier->status}.");
    }

    /**
     * Sync supplier_items pivot rows from "material:<id>" and "product:<id>" values.
     *
     * @param  array<int, string>  $selectedKeys
     */
    protected function syncSupplierItems(Supplier $supplier, array $selectedKeys): void
    {
        SupplierItem::where('supplier_id', $supplier->id)->delete();

        $seen = [];
        foreach ($selectedKeys as $key) {
            if (!preg_match('/^(material|product):(\d+)$/', (string) $key, $m)) {
                continue;
            }
            $canonical = "{$m[1]}:{$m[2]}";
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;

            SupplierItem::create([
                'supplier_id' => $supplier->id,
                'item_type'   => $m[1],
                'material_id' => $m[1] === 'material' ? (int) $m[2] : null,
                'product_id'  => $m[1] === 'product' ? (int) $m[2] : null,
            ]);
        }
    }

    protected function generateNextSupplierCode(): string
    {
        $existingCodes = Supplier::withTrashed()
            ->pluck('code')
            ->map(fn ($code) => strtoupper((string) $code))
            ->flip()
            ->all();

        $number = 1;
        do {
            $candidate = 'SUP-' . str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $number++;
        } while (isset($existingCodes[$candidate]));

        return $candidate;
    }
}
