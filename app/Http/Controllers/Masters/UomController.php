<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\ForeignKeyUsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UomController extends Controller
{
    public function __construct(protected ForeignKeyUsageService $fkUsage)
    {
    }

    public function index(Request $request)
    {
        $query = Uom::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('uom_name', "%{$search}%")
                  ->orWhereLike('uom_code', "%{$search}%");
            });
        }

        $typeFilter = $request->input('uom_type') ?? $request->input('category');
        if ($typeFilter) {
            $normalizedType = Uom::normalizeUomType($typeFilter);
            $query->where(function ($q) use ($normalizedType) {
                $q->where('uom_type', $normalizedType)
                  ->orWhere(function ($legacy) use ($normalizedType) {
                      $legacy->whereNull('uom_type')
                             ->where('category', Uom::legacyCategoryForType($normalizedType));
                  });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $uoms = $query->orderBy('uom_name')->paginate(15)->withQueryString();

        $uomIds = $uoms->pluck('id')->all();
        $fkBreakdowns = $this->fkUsage->getUsageBreakdownsForIds('uoms', $uomIds);
        $codeKeys = collect($uoms->items())
            ->map(fn ($u) => mb_strtolower(trim((string) $u->uom_code)))
            ->filter(fn ($c) => $c !== '')
            ->unique()
            ->values()
            ->all();

        $usedParamCodes = [];
        $usedQcCodes = [];
        if ($codeKeys !== []) {
            $usedParamCodes = array_flip(
                DB::table('parameters')
                    ->selectRaw('LOWER(TRIM(uom)) AS uom_key')
                    ->whereNull('deleted_at')
                    ->whereIn(DB::raw('LOWER(TRIM(uom))'), $codeKeys)
                    ->distinct()
                    ->pluck('uom_key')
                    ->all()
            );
            $usedQcCodes = array_flip(
                DB::table('qc_tests')
                    ->selectRaw('LOWER(TRIM(uom)) AS uom_key')
                    ->whereNull('deleted_at')
                    ->whereIn(DB::raw('LOWER(TRIM(uom))'), $codeKeys)
                    ->distinct()
                    ->pluck('uom_key')
                    ->all()
            );
        }

        $usedIds = [];
        foreach ($uoms as $uom) {
            $codeLower = mb_strtolower(trim((string) $uom->uom_code));
            if (!empty($fkBreakdowns[$uom->id])
                || ($codeLower !== '' && (isset($usedParamCodes[$codeLower]) || isset($usedQcCodes[$codeLower])))) {
                $usedIds[$uom->id] = true;
            }
        }

        $uomTypes = Uom::UOM_TYPES;
        $precisionOptions = Uom::PRECISION_OPTIONS;

        return view('masters.uoms.index', compact('uoms', 'usedIds', 'uomTypes', 'precisionOptions'));
    }

    public function show(Uom $uom)
    {
        $usage = $this->getUomUsage($uom);
        $inUse = !empty($usage);

        if (request()->wantsJson()) {
            return response()->json([
                'id'                 => $uom->id,
                'uom_name'           => $uom->uom_name,
                'uom_code'           => $uom->uom_code,
                'uom_type'           => $uom->resolved_uom_type,
                'decimal_precision'  => (int) ($uom->decimal_precision ?? 2),
                'precision_label'    => Uom::PRECISION_OPTIONS[(int) ($uom->decimal_precision ?? 2)] ?? (string) $uom->decimal_precision,
                'is_stock_unit'      => (bool) $uom->is_stock_unit,
                'eligibility_label'  => $uom->is_stock_unit ? 'Stock Unit' : 'Process Unit',
                'description'        => $uom->description,
                'status'             => $uom->status,
                'in_use'             => $inUse,
                'usage_breakdown'    => $usage,
                'created_at'         => optional($uom->created_at)->format('d-m-Y H:i'),
                'updated_at'         => optional($uom->updated_at)->format('d-m-Y H:i'),
            ]);
        }

        return view('masters.uoms.show', compact('uom', 'usage', 'inUse'));
    }

    public function create()
    {
        $uomTypes = Uom::UOM_TYPES;
        $precisionOptions = Uom::PRECISION_OPTIONS;
        return view('masters.uoms.create', compact('uomTypes', 'precisionOptions'));
    }

    public function store(Request $request)
    {
        $this->normalizeRequestInputs($request);

        $validated = $request->validate([
            'uom_name'          => ['required', 'string', 'max:100'],
            'uom_code'          => ['required', 'string', 'max:20'],
            'uom_type'          => ['required', Rule::in(Uom::UOM_TYPES)],
            'decimal_precision' => ['required', 'integer', 'in:0,1,2,3,4'],
            'description'       => ['nullable', 'string', 'max:500'],
            'status'            => ['required', 'in:Active,Inactive'],
        ]);

        // Trimmed case-insensitive uniqueness check against non-deleted rows
        $errors = $this->validateCaseInsensitiveUniqueness($validated['uom_name'], $validated['uom_code']);
        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        $uomType = $validated['uom_type'];
        $uom = Uom::create([
            'uom_name'          => $validated['uom_name'],
            'uom_code'          => $validated['uom_code'],
            'uom_type'          => $uomType,
            'category'          => Uom::legacyCategoryForType($uomType),
            'decimal_precision' => (int) $validated['decimal_precision'],
            'description'       => $validated['description'] ?? null,
            'is_stock_unit'     => Uom::isStockType($uomType),
            'status'            => $validated['status'],
        ]);

        AuditService::log('masters', 'create_uom', $uom->uom_code, null, $uom->toArray(), 'Created UOM');

        return redirect()->route('masters.uoms.index')->with('success', "UOM '{$uom->uom_name} ({$uom->uom_code})' created.");
    }

    public function edit(Uom $uom)
    {
        if (request()->wantsJson()) {
            return response()->json($uom);
        }

        $uomTypes = Uom::UOM_TYPES;
        $precisionOptions = Uom::PRECISION_OPTIONS;
        $inUse = $this->isUomInUse($uom);

        return view('masters.uoms.edit', compact('uom', 'uomTypes', 'precisionOptions', 'inUse'));
    }

    public function update(Request $request, Uom $uom)
    {
        $this->normalizeRequestInputs($request);

        // If uom_code is omitted (e.g. readonly field), preserve existing uom_code for uniqueness validation
        if (!$request->filled('uom_code')) {
            $request->merge(['uom_code' => $uom->uom_code]);
        }

        $validated = $request->validate([
            'uom_name'          => ['required', 'string', 'max:100'],
            'uom_code'          => ['required', 'string', 'max:20'],
            'uom_type'          => ['required', Rule::in(Uom::UOM_TYPES)],
            'decimal_precision' => ['required', 'integer', 'in:0,1,2,3,4'],
            'description'       => ['nullable', 'string', 'max:500'],
            'status'            => ['required', 'in:Active,Inactive'],
        ]);

        $errors = $this->validateCaseInsensitiveUniqueness($validated['uom_name'], $validated['uom_code'], $uom->id);
        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        $old = $uom->toArray();
        $uomType = $validated['uom_type'];

        $uom->update([
            'uom_name'          => $validated['uom_name'],
            'uom_code'          => $validated['uom_code'],
            'uom_type'          => $uomType,
            'category'          => Uom::legacyCategoryForType($uomType),
            'decimal_precision' => (int) $validated['decimal_precision'],
            'description'       => $validated['description'] ?? null,
            'status'            => $validated['status'],
        ]);

        AuditService::log('masters', 'update_uom', $uom->uom_code, $old, $uom->fresh()->toArray(), 'Updated UOM');

        return redirect()->route('masters.uoms.index')->with('success', "UOM '{$uom->uom_name}' updated.");
    }

    public function toggleStatus(Uom $uom)
    {
        $old = $uom->status;
        $uom->update(['status' => $uom->status === 'Active' ? 'Inactive' : 'Active']);
        AuditService::log('masters', 'toggle_uom_status', $uom->uom_code, $old, $uom->status, 'Toggled UOM Status');

        return redirect()->route('masters.uoms.index')->with('success', "UOM '{$uom->uom_name}' is now {$uom->status}.");
    }

    public function destroy(Uom $uom)
    {
        if ($this->isUomInUse($uom)) {
            $msg = "UOM '{$uom->uom_name}' is referenced by existing records and cannot be deleted. Deactivate it instead.";
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->route('masters.uoms.index')->with('error', $msg);
        }

        $old = $uom->toArray();
        $code = $uom->uom_code;
        $name = $uom->uom_name;
        $uom->delete();

        AuditService::log('masters', 'delete_uom', $code, $old, null, 'Soft-deleted UOM');

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => "UOM '{$name}' deleted."]);
        }

        return redirect()->route('masters.uoms.index')->with('success', "UOM '{$name}' deleted.");
    }

    protected function normalizeRequestInputs(Request $request): void
    {
        if ($request->has('name') && !$request->has('uom_name')) {
            $request->merge(['uom_name' => $request->input('name')]);
        }
        if ($request->has('symbol') && !$request->has('uom_code')) {
            $request->merge(['uom_code' => $request->input('symbol')]);
        }
        if ($request->has('code') && !$request->has('uom_code')) {
            $request->merge(['uom_code' => $request->input('code')]);
        }
        if ($request->has('decimal_places') && !$request->has('decimal_precision')) {
            $request->merge(['decimal_precision' => $request->input('decimal_places')]);
        }
        if ($request->has('category') && !$request->has('uom_type')) {
            $request->merge(['uom_type' => $request->input('category')]);
        }
        if (!$request->has('uom_type')) {
            $request->merge(['uom_type' => 'Other']);
        } else {
            $request->merge(['uom_type' => Uom::normalizeUomType($request->input('uom_type'))]);
        }
        if (!$request->has('decimal_precision') || $request->input('decimal_precision') === null) {
            $request->merge(['decimal_precision' => 2]);
        }
        if (!$request->has('status') || $request->input('status') === null) {
            $request->merge(['status' => 'Active']);
        }

        $request->merge([
            'uom_name'    => trim((string) $request->input('uom_name')),
            'uom_code'    => trim((string) $request->input('uom_code')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ]);
    }

    protected function validateCaseInsensitiveUniqueness(string $name, string $code, ?int $ignoreId = null): array
    {
        $errors = [];

        $nameExists = Uom::whereRaw('LOWER(TRIM(uom_name)) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($nameExists) {
            $errors['uom_name'] = ['The UOM Name has already been taken.'];
        }

        $codeExists = Uom::whereRaw('LOWER(TRIM(uom_code)) = ?', [mb_strtolower($code)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($codeExists) {
            $errors['uom_code'] = ['The UOM Code has already been taken.'];
        }

        return $errors;
    }

    protected function getUomUsage(Uom $uom): array
    {
        $codeLower = mb_strtolower(trim((string) $uom->uom_code));

        return $this->fkUsage->getUsageBreakdown('uoms', $uom->id, 'id', [
            'Process Parameters' => fn() => $codeLower !== ''
                ? DB::table('parameters')->whereNull('deleted_at')->whereRaw('LOWER(TRIM(uom)) = ?', [$codeLower])->count()
                : 0,
            'QC Tests' => fn() => $codeLower !== ''
                ? DB::table('qc_tests')->whereNull('deleted_at')->whereRaw('LOWER(TRIM(uom)) = ?', [$codeLower])->count()
                : 0,
        ]);
    }

    protected function isUomInUse(Uom $uom): bool
    {
        return !empty($this->getUomUsage($uom));
    }
}
