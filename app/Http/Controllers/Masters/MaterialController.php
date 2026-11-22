<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\ForeignKeyUsageService;
use Illuminate\Http\Request;

class MaterialController extends Controller
{
    public function __construct(protected ForeignKeyUsageService $fkUsage)
    {
    }

    public function index(Request $request)
    {
        $query = Material::with(['baseUom', 'category.parent']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('material_code', 'like', "%{$search}%")
                  ->orWhere('grade', 'like', "%{$search}%")
                  ->orWhere('hsn_code', 'like', "%{$search}%");
            });
        }

        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        } elseif ($legacyCat = $request->input('category')) {
            $query->where('material_category', $legacyCat);
        }

        if ($type = $request->input('material_type') ?? $request->input('type')) {
            $query->where('material_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $materials = $query->latest()->paginate($perPage)->withQueryString();
        $categories = MaterialCategory::dropdownOptions();

        return view('masters.materials.index', compact('materials', 'categories'));
    }

    public function create()
    {
        $uoms = Uom::dropdownOptions(true);
        $categories = MaterialCategory::dropdownOptions();
        $categoryMeta = $this->buildCategoryMetaMap($categories);

        return view('masters.materials.create', compact('uoms', 'categories', 'categoryMeta'));
    }

    public function store(Request $request)
    {
        if ($request->has('storage_conditions') && !$request->has('storage_condition')) {
            $request->merge(['storage_condition' => $request->input('storage_conditions')]);
        }

        $this->resolveCategoryBackwardCompat($request);

        $validated = $request->validate([
            'material_code'     => 'required|string|max:30|unique:materials,material_code',
            'name'              => 'required|string|max:150',
            'category_id'       => 'required|exists:material_categories,id',
            'material_type'     => 'required|in:Solid,Liquid,Powder,Gas',
            'grade'             => 'nullable|string|max:50',
            'hsn_code'          => 'nullable|string|max:20',
            'base_uom_id'       => 'required|exists:uoms,id',
            'alternate_uom_id'  => 'nullable|exists:uoms,id',
            'conversion_factor' => 'nullable|numeric|min:0.0001',
            'shelf_life'        => 'nullable|integer|min:1',
            'storage_condition' => 'nullable|string',
            'min_stock'         => 'nullable|numeric|min:0',
            'status'            => 'required|in:Active,Inactive',
        ]);

        $category = MaterialCategory::findOrFail($validated['category_id']);
        if ($category->status !== 'Active') {
            return back()->withInput()->withErrors([
                'category_id' => ['Selected Material Category must be Active.'],
            ]);
        }

        $validated['material_category'] = $request->input('material_category') ?: 'Raw';
        $validated['lot_tracking'] = $request->boolean('lot_tracking', (bool) $category->inventory_applicable);
        $validated['qc_required'] = $category->qc_applicable
            ? $request->boolean('qc_required', false)
            : false;

        $material = Material::create($validated);
        AuditService::log('masters', $material->material_code, 'create', null, $material->toArray(), 'Created material');

        return redirect()->route('masters.materials.index')->with('success', "Material '{$material->name}' created successfully.");
    }

    public function show(Material $material)
    {
        $material->load(['baseUom', 'category.parent', 'stockLots']);
        return view('masters.materials.show', compact('material'));
    }

    public function edit(Material $material)
    {
        $uoms = Uom::dropdownOptions(true, $material->base_uom_id);
        $categories = MaterialCategory::dropdownOptions($material->category_id);
        $categoryMeta = $this->buildCategoryMetaMap($categories);

        return view('masters.materials.edit', compact('material', 'uoms', 'categories', 'categoryMeta'));
    }

    public function update(Request $request, Material $material)
    {
        if ($request->has('storage_conditions') && !$request->has('storage_condition')) {
            $request->merge(['storage_condition' => $request->input('storage_conditions')]);
        }

        $this->resolveCategoryBackwardCompat($request, $material);

        $validated = $request->validate([
            'name'              => 'required|string|max:150',
            'category_id'       => 'required|exists:material_categories,id',
            'material_type'     => 'required|in:Solid,Liquid,Powder,Gas',
            'grade'             => 'nullable|string|max:50',
            'hsn_code'          => 'nullable|string|max:20',
            'base_uom_id'       => 'required|exists:uoms,id',
            'alternate_uom_id'  => 'nullable|exists:uoms,id',
            'conversion_factor' => 'nullable|numeric|min:0.0001',
            'shelf_life'        => 'nullable|integer|min:1',
            'storage_condition' => 'nullable|string',
            'min_stock'         => 'nullable|numeric|min:0',
            'status'            => 'required|in:Active,Inactive',
        ]);

        $category = MaterialCategory::findOrFail($validated['category_id']);
        if ((int) $validated['category_id'] !== (int) $material->category_id && $category->status !== 'Active') {
            return back()->withInput()->withErrors([
                'category_id' => ['Selected Material Category must be Active.'],
            ]);
        }

        $validated['material_category'] = $material->material_category ?: 'Raw';
        $validated['lot_tracking'] = $request->has('lot_tracking')
            ? $request->boolean('lot_tracking')
            : (bool) $material->lot_tracking;
        $validated['qc_required'] = $category->qc_applicable
            ? $request->boolean('qc_required', (bool) $material->qc_required)
            : false;

        $old = $material->toArray();
        $material->update($validated);
        AuditService::log('masters', $material->material_code, 'update', $old, $material->toArray(), 'Updated material');

        return redirect()->route('masters.materials.index')->with('success', "Material '{$material->name}' updated successfully.");
    }

    public function destroy(Material $material)
    {
        if ($this->fkUsage->isInUse('materials', $material->id)) {
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }

        try {
            $old = $material->toArray();
            $material->delete();
            AuditService::log('masters', $material->material_code, 'delete', $old, null, 'Deleted material');

            return redirect()->route('masters.materials.index')->with('success', 'Material deleted successfully.');
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }
    }

    public function toggleStatus(Material $material)
    {
        $old = $material->status;
        $material->status = ($material->status === 'Active') ? 'Inactive' : 'Active';
        $material->save();

        AuditService::log('masters', $material->material_code, 'status_change', ['status' => $old], ['status' => $material->status], 'Toggled material status');

        return redirect()->back()->with('success', "Material '{$material->name}' status updated to {$material->status}.");
    }

    protected function resolveCategoryBackwardCompat(Request $request, ?Material $existing = null): void
    {
        if (!$request->filled('category_id')) {
            $legacyCat = $request->input('material_category');
            $legacyType = $request->input('material_type');
            if ($legacyCat || $legacyType) {
                $lookup = $legacyCat ?: $legacyType;
                $matched = MaterialCategory::whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(trim((string) $lookup)) . '%'])
                    ->orWhereRaw('LOWER(code) = ?', [mb_strtolower(trim((string) $lookup))])
                    ->value('id');
                if (!$matched) {
                    $matched = $existing?->category_id ?: MaterialCategory::where('status', 'Active')->value('id');
                }
                if ($matched) {
                    $request->merge(['category_id' => $matched]);
                }
            } elseif ($existing?->category_id) {
                $request->merge(['category_id' => $existing->category_id]);
            }
        }

        if (!$request->filled('material_type') || !in_array($request->input('material_type'), ['Solid', 'Liquid', 'Powder', 'Gas'], true)) {
            $request->merge(['material_type' => $existing?->material_type ?: 'Solid']);
        }
    }

    protected function buildCategoryMetaMap($categories): array
    {
        $map = [];
        foreach ($categories as $cat) {
            $map[$cat->id] = [
                'default_uom_id'                    => $cat->default_uom_id,
                'purchase_applicable'               => (bool) $cat->purchase_applicable,
                'production_consumption_applicable' => (bool) $cat->production_consumption_applicable,
                'production_output_applicable'      => (bool) $cat->production_output_applicable,
                'inventory_applicable'              => (bool) $cat->inventory_applicable,
                'sales_applicable'                  => (bool) $cat->sales_applicable,
                'qc_applicable'                     => (bool) $cat->qc_applicable,
            ];
        }
        return $map;
    }
}
