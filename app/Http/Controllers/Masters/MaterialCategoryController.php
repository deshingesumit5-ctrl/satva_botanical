<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\MaterialCategory;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\ForeignKeyUsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MaterialCategoryController extends Controller
{
    public function __construct(protected ForeignKeyUsageService $fkUsage)
    {
    }

    public function index(Request $request)
    {
        $query = MaterialCategory::with(['parent', 'defaultUom']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                  ->orWhereLike('code', "%{$search}%");
            });
        }

        if ($parentId = $request->input('parent_id')) {
            $query->where('parent_id', $parentId);
        }

        foreach (array_keys(MaterialCategory::FLAG_FIELDS) as $flagCol) {
            $val = $request->input($flagCol);
            if ($val !== null && $val !== '') {
                $boolVal = in_array((string) $val, ['1', 'true', 'yes', 'Yes'], true);
                $query->where($flagCol, $boolVal);
            }
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $categories = $query->orderBy('name')->paginate(15)->withQueryString();

        $catIds = $categories->pluck('id')->all();
        $breakdowns = $this->fkUsage->getUsageBreakdownsForIds('material_categories', $catIds);
        $usedIds = [];
        foreach ($breakdowns as $id => $usage) {
            if (!empty($usage)) {
                $usedIds[$id] = true;
            }
        }

        $parentOptions = MaterialCategory::dropdownOptions();
        $flagFields = MaterialCategory::FLAG_FIELDS;

        return view('masters.material-categories.index', compact('categories', 'usedIds', 'parentOptions', 'flagFields'));
    }

    public function show(MaterialCategory $materialCategory)
    {
        $materialCategory->load(['parent', 'defaultUom']);
        $usage = $this->fkUsage->getUsageBreakdown('material_categories', $materialCategory->id);
        $inUse = !empty($usage);

        if (request()->wantsJson()) {
            return response()->json([
                'id'                                => $materialCategory->id,
                'name'                              => $materialCategory->name,
                'code'                              => $materialCategory->code,
                'parent_id'                         => $materialCategory->parent_id,
                'parent_path'                       => $materialCategory->parent ? $materialCategory->parent->full_path : '-',
                'full_path'                         => $materialCategory->full_path,
                'description'                       => $materialCategory->description,
                'default_uom'                       => $materialCategory->defaultUom ? $materialCategory->defaultUom->display_label : '-',
                'purchase_applicable'               => (bool) $materialCategory->purchase_applicable,
                'production_consumption_applicable' => (bool) $materialCategory->production_consumption_applicable,
                'production_output_applicable'      => (bool) $materialCategory->production_output_applicable,
                'inventory_applicable'              => (bool) $materialCategory->inventory_applicable,
                'sales_applicable'                  => (bool) $materialCategory->sales_applicable,
                'qc_applicable'                     => (bool) $materialCategory->qc_applicable,
                'status'                            => $materialCategory->status,
                'in_use'                            => $inUse,
                'usage_breakdown'                   => $usage,
            ]);
        }

        return view('masters.material-categories.show', compact('materialCategory', 'usage', 'inUse'));
    }

    public function create()
    {
        $parentOptions = MaterialCategory::dropdownOptions();
        $uoms = Uom::dropdownOptions(false);
        $flagFields = MaterialCategory::FLAG_FIELDS;

        return view('masters.material-categories.create', compact('parentOptions', 'uoms', 'flagFields'));
    }

    public function store(Request $request)
    {
        $this->normalizeInputs($request);

        $validated = $request->validate([
            'name'                              => ['required', 'string', 'max:100'],
            'code'                              => ['required', 'string', 'max:30'],
            'parent_id'                         => ['nullable', 'exists:material_categories,id'],
            'description'                       => ['nullable', 'string', 'max:1000'],
            'default_uom_id'                    => ['nullable', 'exists:uoms,id'],
            'purchase_applicable'               => ['required', 'boolean'],
            'production_consumption_applicable' => ['required', 'boolean'],
            'production_output_applicable'      => ['required', 'boolean'],
            'inventory_applicable'              => ['required', 'boolean'],
            'sales_applicable'                  => ['required', 'boolean'],
            'qc_applicable'                     => ['required', 'boolean'],
            'status'                            => ['required', 'in:Active,Inactive'],
        ]);

        $errors = $this->validateRules($validated);
        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        $category = MaterialCategory::create([
            'name'                              => $validated['name'],
            'code'                              => $validated['code'],
            'parent_id'                         => $validated['parent_id'] ?? null,
            'description'                       => $validated['description'] ?? null,
            'default_uom_id'                    => $validated['default_uom_id'] ?? null,
            'purchase_applicable'               => (bool) $validated['purchase_applicable'],
            'production_consumption_applicable' => (bool) $validated['production_consumption_applicable'],
            'production_output_applicable'      => (bool) $validated['production_output_applicable'],
            'inventory_applicable'              => (bool) $validated['inventory_applicable'],
            'sales_applicable'                  => (bool) $validated['sales_applicable'],
            'qc_applicable'                     => (bool) $validated['qc_applicable'],
            'status'                            => $validated['status'],
            'created_by'                        => Auth::id(),
            'updated_by'                        => Auth::id(),
        ]);

        AuditService::log('masters', 'create_material_category', $category->code, null, $category->toArray(), 'Created material category');

        return redirect()->route('masters.material-categories.index')
            ->with('success', "Material Category '{$category->name} ({$category->code})' created.");
    }

    public function edit(MaterialCategory $materialCategory)
    {
        if (request()->wantsJson()) {
            return response()->json($materialCategory);
        }

        $parentOptions = MaterialCategory::dropdownOptions($materialCategory->parent_id, $materialCategory->id);
        $uoms = Uom::dropdownOptions(false, $materialCategory->default_uom_id);
        $flagFields = MaterialCategory::FLAG_FIELDS;
        $usedByMaterials = $materialCategory->materials()->exists();
        $canOverrideCode = Auth::user()?->hasPermission('masters.material_categories.override') ?? false;

        return view('masters.material-categories.edit', compact(
            'materialCategory',
            'parentOptions',
            'uoms',
            'flagFields',
            'usedByMaterials',
            'canOverrideCode'
        ));
    }

    public function update(Request $request, MaterialCategory $materialCategory)
    {
        $this->normalizeInputs($request);

        $validated = $request->validate([
            'name'                              => ['required', 'string', 'max:100'],
            'code'                              => ['required', 'string', 'max:30'],
            'parent_id'                         => ['nullable', 'exists:material_categories,id'],
            'description'                       => ['nullable', 'string', 'max:1000'],
            'default_uom_id'                    => ['nullable', 'exists:uoms,id'],
            'purchase_applicable'               => ['required', 'boolean'],
            'production_consumption_applicable' => ['required', 'boolean'],
            'production_output_applicable'      => ['required', 'boolean'],
            'inventory_applicable'              => ['required', 'boolean'],
            'sales_applicable'                  => ['required', 'boolean'],
            'qc_applicable'                     => ['required', 'boolean'],
            'status'                            => ['required', 'in:Active,Inactive'],
            'override_reason'                   => ['nullable', 'string', 'max:500'],
        ]);

        $errors = $this->validateRules($validated, $materialCategory);

        // Code-change guard if used by any materials
        $codeChanged = trim((string) $validated['code']) !== trim((string) $materialCategory->code);
        $overrideUsed = false;
        if ($codeChanged && $materialCategory->materials()->exists()) {
            $canOverride = Auth::user()?->hasPermission('masters.material_categories.override') ?? false;
            if (!$canOverride) {
                $errors['code'] = ['Category code cannot be changed while materials reference this category (Override permission required).'];
            } elseif (empty(trim((string) ($validated['override_reason'] ?? '')))) {
                $errors['override_reason'] = ['A mandatory override reason is required to change the code of a category used by materials.'];
            } else {
                $overrideUsed = true;
            }
        }

        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        $old = $materialCategory->toArray();

        $materialCategory->update([
            'name'                              => $validated['name'],
            'code'                              => $validated['code'],
            'parent_id'                         => $validated['parent_id'] ?? null,
            'description'                       => $validated['description'] ?? null,
            'default_uom_id'                    => $validated['default_uom_id'] ?? null,
            'purchase_applicable'               => (bool) $validated['purchase_applicable'],
            'production_consumption_applicable' => (bool) $validated['production_consumption_applicable'],
            'production_output_applicable'      => (bool) $validated['production_output_applicable'],
            'inventory_applicable'              => (bool) $validated['inventory_applicable'],
            'sales_applicable'                  => (bool) $validated['sales_applicable'],
            'qc_applicable'                     => (bool) $validated['qc_applicable'],
            'status'                            => $validated['status'],
            'updated_by'                        => Auth::id(),
        ]);

        $newData = $materialCategory->fresh()->toArray();
        if ($overrideUsed) {
            AuditService::log(
                'masters',
                'override_material_category_code',
                $materialCategory->code,
                $old,
                $newData,
                $validated['override_reason']
            );
        } else {
            AuditService::log('masters', 'update_material_category', $materialCategory->code, $old, $newData, 'Updated material category');
        }

        return redirect()->route('masters.material-categories.index')
            ->with('success', "Material Category '{$materialCategory->name}' updated.");
    }

    public function toggleStatus(MaterialCategory $materialCategory)
    {
        $old = $materialCategory->status;
        $materialCategory->update([
            'status'     => $old === 'Active' ? 'Inactive' : 'Active',
            'updated_by' => Auth::id(),
        ]);

        AuditService::log('masters', 'toggle_material_category_status', $materialCategory->code, $old, $materialCategory->status, 'Toggled material category status');

        return redirect()->route('masters.material-categories.index')
            ->with('success', "Material Category '{$materialCategory->name}' is now {$materialCategory->status}.");
    }

    public function destroy(MaterialCategory $materialCategory)
    {
        if ($this->fkUsage->isInUse('material_categories', $materialCategory->id)) {
            $msg = "Material Category '{$materialCategory->name}' is referenced by existing materials or child categories and cannot be deleted. Deactivate it instead.";
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->route('masters.material-categories.index')->with('error', $msg);
        }

        $old = $materialCategory->toArray();
        $code = $materialCategory->code;
        $name = $materialCategory->name;
        $materialCategory->delete();

        AuditService::log('masters', 'delete_material_category', $code, $old, null, 'Soft-deleted material category');

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Material Category '{$name}' deleted."]);
        }

        return redirect()->route('masters.material-categories.index')
            ->with('success', "Material Category '{$name}' deleted.");
    }

    protected function normalizeInputs(Request $request): void
    {
        $request->merge([
            'name'           => trim((string) $request->input('name')),
            'code'           => trim((string) $request->input('code')),
            'parent_id'      => $request->filled('parent_id') ? (int) $request->input('parent_id') : null,
            'default_uom_id' => $request->filled('default_uom_id') ? (int) $request->input('default_uom_id') : null,
            'description'    => $request->filled('description') ? trim((string) $request->input('description')) : null,
            'status'         => $request->input('status') ?: 'Active',
        ]);
    }

    protected function validateRules(array $validated, ?MaterialCategory $existing = null): array
    {
        $errors = [];
        $ignoreId = $existing?->id;

        $nameExists = MaterialCategory::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($validated['name'])])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($nameExists) {
            $errors['name'] = ['The Category Name has already been taken.'];
        }

        $codeExists = MaterialCategory::whereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower($validated['code'])])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($codeExists) {
            $errors['code'] = ['The Category Code has already been taken.'];
        }

        if (!empty($validated['parent_id'])) {
            $parentId = (int) $validated['parent_id'];
            $modelForCycle = $existing ?? new MaterialCategory();
            if ($modelForCycle->wouldCreateCycle($parentId)) {
                $errors['parent_id'] = ['Circular parent category chain detected or self-parent selected.'];
            } else {
                $parent = MaterialCategory::find($parentId);
                if ($parent && $parent->status !== 'Active' && (!$existing || (int) $existing->parent_id !== $parentId)) {
                    $errors['parent_id'] = ['Selected Parent Category must be Active.'];
                }
            }
        }

        if (!empty($validated['default_uom_id'])) {
            $uom = Uom::find($validated['default_uom_id']);
            if ($uom && $uom->status !== 'Active' && (!$existing || (int) $existing->default_uom_id !== (int) $uom->id)) {
                $errors['default_uom_id'] = ['Default UOM must be Active.'];
            }
        }

        return $errors;
    }
}
