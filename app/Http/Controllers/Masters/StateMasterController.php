<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\StateMaster;
use App\Models\StateMasterAudit;
use App\Services\AuditService;
use App\Services\ForeignKeyUsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class StateMasterController extends Controller
{
    private ?array $dependencySchemaMemo = null;

    public function __construct(protected ForeignKeyUsageService $fkUsage)
    {
    }

    public function index(Request $request)
    {
        $query = $this->buildFilteredQuery($request);

        $sortBy = in_array($request->input('sort'), ['state_name', 'gst_state_code', 'id'], true)
            ? $request->input('sort')
            : 'gst_state_code';
        $sortDir = strtolower((string) $request->input('direction')) === 'desc' ? 'desc' : 'asc';

        $states = $query->orderBy($sortBy, $sortDir)->orderBy('id')->paginate(15)->withQueryString();
        $dependencyCounts = [];
        $stateTypes = StateMaster::STATE_TYPES;

        return view('masters.states.index', compact('states', 'dependencyCounts', 'stateTypes', 'sortBy', 'sortDir'));
    }

    public function export(Request $request)
    {
        $query = $this->buildFilteredQuery($request);
        $sortBy = in_array($request->input('sort'), ['state_name', 'gst_state_code', 'id'], true)
            ? $request->input('sort')
            : 'gst_state_code';
        $sortDir = strtolower((string) $request->input('direction')) === 'desc' ? 'desc' : 'asc';
        $rows = $query->orderBy($sortBy, $sortDir)->get();

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="state_master_' . date('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel opening
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['State ID', 'State Name', 'GST State Code', 'State Type', 'Remarks', 'Status', 'Created Date']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->id,
                    $row->state_name,
                    '="' . $row->gst_state_code . '"',
                    $row->state_type,
                    $row->remarks ?? '',
                    $row->status,
                    optional($row->created_at)->format('d-m-Y'),
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function show(StateMaster $state)
    {
        $state->load(['audits.changedByUser']);
        $dependencies = $this->getDependencySummary($state);

        if (request()->wantsJson()) {
            return response()->json([
                'id'               => $state->id,
                'state_name'       => $state->state_name,
                'gst_state_code'   => $state->gst_state_code,
                'state_type'       => $state->state_type,
                'state_type_label' => $state->state_type_label,
                'remarks'          => $state->remarks,
                'status'           => $state->status,
                'created_at'       => optional($state->created_at)->format('d-m-Y H:i'),
                'updated_at'       => optional($state->updated_at)->format('d-m-Y H:i'),
                'dependencies'     => $dependencies,
                'audits'           => $state->audits->map(fn($a) => [
                    'action_type' => $a->action_type,
                    'changed_by'  => $a->changedByUser?->name ?? 'System',
                    'changed_at'  => optional($a->changed_at)->format('d-m-Y H:i:s'),
                    'old_values'  => $a->old_values,
                    'new_values'  => $a->new_values,
                ])->values(),
            ]);
        }

        return view('masters.states.show', compact('state', 'dependencies'));
    }

    public function create()
    {
        $stateTypes = StateMaster::STATE_TYPES;
        $canEditGstCode = true;

        return view('masters.states.create', compact('stateTypes', 'canEditGstCode'));
    }

    public function store(Request $request)
    {
        $this->normalizeInputs($request);

        $validated = $request->validate([
            'state_name'     => ['required', 'string', 'max:150'],
            'gst_state_code' => ['required', 'string', 'max:10'],
            'state_type'     => ['required', Rule::in(array_keys(StateMaster::STATE_TYPES))],
            'remarks'        => ['nullable', 'string', 'max:1000'],
            'status'         => ['required', 'in:Active,Inactive'],
        ]);

        $errors = $this->validateUniqueness($validated['state_name'], $validated['gst_state_code']);
        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        $state = DB::transaction(function () use ($validated) {
            $created = StateMaster::create([
                'state_name'     => $validated['state_name'],
                'gst_state_code' => $validated['gst_state_code'],
                'state_type'     => $validated['state_type'],
                'remarks'        => $validated['remarks'] ?? null,
                'status'         => $validated['status'],
                'created_by'     => Auth::id(),
                'updated_by'     => Auth::id(),
            ]);

            StateMasterAudit::create([
                'state_id'    => $created->id,
                'action_type' => 'CREATE',
                'old_values'  => null,
                'new_values'  => $created->toArray(),
                'changed_by'  => Auth::id(),
                'changed_at'  => now(),
            ]);

            AuditService::log('masters', 'create_state', $created->gst_state_code, null, $created->toArray(), 'Created state master record');

            return $created;
        });

        return redirect()->route('masters.states.index')
            ->with('success', "State '{$state->state_name} ({$state->gst_state_code})' created.");
    }

    public function edit(StateMaster $state)
    {
        if (request()->wantsJson()) {
            return response()->json($state);
        }

        $stateTypes = StateMaster::STATE_TYPES;
        $dependencies = $this->getDependencySummary($state);
        $user = Auth::user();
        $canEditGstCode = $user ? $user->hasPermission('masters.states.edit_gst_code') : false;
        $canOverride = $user ? $user->hasPermission('masters.states.override') : false;

        return view('masters.states.edit', compact('state', 'stateTypes', 'dependencies', 'canEditGstCode', 'canOverride'));
    }

    public function update(Request $request, StateMaster $state)
    {
        $this->normalizeInputs($request);

        if (!$request->filled('gst_state_code')) {
            $request->merge(['gst_state_code' => $state->gst_state_code]);
        }

        $validated = $request->validate([
            'state_name'      => ['required', 'string', 'max:150'],
            'gst_state_code'  => ['required', 'string', 'max:10'],
            'state_type'      => ['required', Rule::in(array_keys(StateMaster::STATE_TYPES))],
            'remarks'         => ['nullable', 'string', 'max:1000'],
            'status'          => ['required', 'in:Active,Inactive'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $errors = $this->validateUniqueness($validated['state_name'], $validated['gst_state_code'], $state->id);

        $codeChanged = trim((string) $validated['gst_state_code']) !== trim((string) $state->gst_state_code);
        $dependencies = $this->getDependencySummary($state);
        $isReferenced = ($dependencies['total'] ?? 0) > 0;
        $user = Auth::user();

        if ($codeChanged) {
            if ($user && !$user->hasPermission('masters.states.edit_gst_code')) {
                $errors['gst_state_code'] = ['Editing GST State Code requires the "Edit GST State Code" permission.'];
            } elseif ($isReferenced) {
                if ($user && !$user->hasPermission('masters.states.override')) {
                    $errors['gst_state_code'] = ['This state is already referenced. Changing the GST State Code requires the Override permission.'];
                } elseif (empty(trim((string) ($validated['override_reason'] ?? '')))) {
                    $errors['override_reason'] = ['A mandatory reason is required to override GST State Code when the state is referenced.'];
                }
            }
        }

        if (!empty($errors)) {
            return back()->withInput()->withErrors($errors);
        }

        DB::transaction(function () use ($state, $validated, $codeChanged, $isReferenced) {
            $oldValues = $state->toArray();

            $state->update([
                'state_name'     => $validated['state_name'],
                'gst_state_code' => $validated['gst_state_code'],
                'state_type'     => $validated['state_type'],
                'remarks'        => $validated['remarks'] ?? null,
                'status'         => $validated['status'],
                'updated_by'     => Auth::id(),
            ]);

            $newValues = $state->fresh()->toArray();
            $actionType = ($oldValues['status'] !== $validated['status'])
                ? ($validated['status'] === 'Active' ? 'ACTIVATE' : 'DEACTIVATE')
                : 'UPDATE';

            StateMasterAudit::create([
                'state_id'    => $state->id,
                'action_type' => $actionType,
                'old_values'  => $oldValues,
                'new_values'  => $newValues,
                'changed_by'  => Auth::id(),
                'changed_at'  => now(),
            ]);

            $reason = ($codeChanged && $isReferenced)
                ? 'Override GST State Code: ' . trim((string) $validated['override_reason'])
                : 'Updated state master record';

            AuditService::log('masters', strtolower($actionType) . '_state', $state->gst_state_code, $oldValues, $newValues, $reason);
        });

        return redirect()->route('masters.states.index')
            ->with('success', "State '{$state->state_name}' updated.");
    }

    public function toggleStatus(StateMaster $state)
    {
        DB::transaction(function () use ($state) {
            $oldValues = $state->toArray();
            $newStatus = $state->status === 'Active' ? 'Inactive' : 'Active';
            $actionType = $newStatus === 'Active' ? 'ACTIVATE' : 'DEACTIVATE';

            $state->update([
                'status'     => $newStatus,
                'updated_by' => Auth::id(),
            ]);

            $newValues = $state->fresh()->toArray();

            StateMasterAudit::create([
                'state_id'    => $state->id,
                'action_type' => $actionType,
                'old_values'  => $oldValues,
                'new_values'  => $newValues,
                'changed_by'  => Auth::id(),
                'changed_at'  => now(),
            ]);

            AuditService::log('masters', strtolower($actionType) . '_state', $state->gst_state_code, $oldValues, $newValues, "State {$actionType}");
        });

        return redirect()->route('masters.states.index')
            ->with('success', "State '{$state->state_name}' is now {$state->status}.");
    }

    protected function buildFilteredQuery(Request $request)
    {
        $query = StateMaster::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('state_name', "%{$search}%")
                  ->orWhereLike('gst_state_code', "%{$search}%");
            });
        }

        if ($type = $request->input('state_type')) {
            $query->where('state_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        return $query;
    }

    protected function normalizeInputs(Request $request): void
    {
        $request->merge([
            'state_name'      => trim((string) $request->input('state_name')),
            'gst_state_code'  => trim((string) $request->input('gst_state_code')),
            'remarks'         => $request->filled('remarks') ? trim((string) $request->input('remarks')) : null,
            'status'          => $request->input('status') ?: 'Active',
        ]);
    }

    protected function validateUniqueness(string $name, string $code, ?int $ignoreId = null): array
    {
        $errors = [];

        $nameExists = StateMaster::whereRaw('LOWER(TRIM(state_name)) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($nameExists) {
            $errors['state_name'] = ['The State Name has already been taken.'];
        }

        $codeExists = StateMaster::whereRaw('LOWER(TRIM(gst_state_code)) = ?', [mb_strtolower($code)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($codeExists) {
            $errors['gst_state_code'] = ['The GST State Code has already been taken.'];
        }

        return $errors;
    }

    protected function getDependencySummariesForStates(iterable $states): array
    {
        $stateIds = [];
        foreach ($states as $st) {
            $stateIds[] = $st->id;
        }
        $stateIds = array_values(array_unique($stateIds));
        if ($stateIds === []) {
            return [];
        }

        $breakdowns = $this->fkUsage->getUsageBreakdownsForIds(
            'state_master',
            $stateIds,
            'id',
            ['state_master_audit']
        );

        $summaries = [];
        foreach ($stateIds as $id) {
            $bd = $breakdowns[$id] ?? [];
            $summaries[$id] = [
                'total'                => array_sum($bd),
                'active_registrations' => 0,
                'pending_documents'    => 0,
                'breakdown'            => $bd,
            ];
        }

        $schema = $this->getDependencyTableSchema();

        foreach ($schema['regTables'] as $regTable) {
            $rows = DB::table($regTable)
                ->select('state_id')
                ->selectRaw('COUNT(*) AS cnt')
                ->whereIn('state_id', $stateIds)
                ->where('status', 'Active')
                ->groupBy('state_id')
                ->get();
            foreach ($rows as $row) {
                if (isset($summaries[$row->state_id])) {
                    $summaries[$row->state_id]['active_registrations'] += (int) $row->cnt;
                }
            }
        }

        $stateIdSet = array_flip($stateIds);
        foreach ($schema['docTables'] as $docTable => $meta) {
            $stateCols = $meta['stateCols'];
            $q = DB::table($docTable)->select($stateCols);
            if ($meta['statusCol'] === 'status') {
                $q->whereNotIn('status', ['Cancelled', 'Closed', 'Paid']);
            } elseif ($meta['statusCol'] === 'payment_status') {
                $q->whereNotIn('payment_status', ['Paid']);
            }
            $q->where(function ($sub) use ($stateCols, $stateIds) {
                foreach ($stateCols as $col) {
                    $sub->orWhereIn($col, $stateIds);
                }
            });
            foreach ($q->get() as $docRow) {
                $matched = [];
                foreach ($stateCols as $col) {
                    $val = $docRow->{$col};
                    if ($val !== null && isset($stateIdSet[$val])) {
                        $matched[$val] = true;
                    }
                }
                foreach (array_keys($matched) as $matchedStateId) {
                    $summaries[$matchedStateId]['pending_documents']++;
                }
            }
        }

        return $summaries;
    }

    public function getDependencySummary(StateMaster $state): array
    {
        $breakdown = $this->fkUsage->getUsageBreakdown(
            'state_master',
            $state->id,
            'id',
            [],
            ['state_master_audit']
        );

        $schema = $this->getDependencyTableSchema();

        $activeRegs = 0;
        foreach ($schema['regTables'] as $regTable) {
            $activeRegs += DB::table($regTable)
                ->where('state_id', $state->id)
                ->where('status', 'Active')
                ->count();
        }

        $pendingDocs = 0;
        foreach ($schema['docTables'] as $docTable => $meta) {
            $stateCols = $meta['stateCols'];
            $q = DB::table($docTable);
            if ($meta['statusCol'] === 'status') {
                $q->whereNotIn('status', ['Cancelled', 'Closed', 'Paid']);
            } elseif ($meta['statusCol'] === 'payment_status') {
                $q->whereNotIn('payment_status', ['Paid']);
            }
            $q->where(function ($sub) use ($stateCols, $state) {
                foreach ($stateCols as $col) {
                    $sub->orWhere($col, $state->id);
                }
            });
            $pendingDocs += $q->count();
        }

        $totalRefs = array_sum($breakdown);

        return [
            'total'                => $totalRefs,
            'active_registrations' => $activeRegs,
            'pending_documents'    => $pendingDocs,
            'breakdown'            => $breakdown,
        ];
    }

    /**
     * Discover which registration/document tables and state columns exist once per schema.
     *
     * @return array{regTables: array<int, string>, docTables: array<string, array{stateCols: array<int, string>, statusCol: ?string}>}
     */
    private function getDependencyTableSchema(): array
    {
        if ($this->dependencySchemaMemo !== null) {
            return $this->dependencySchemaMemo;
        }

        $resolver = function (): array {
            $regTables = [];
            foreach (['company_gst_registrations', 'supplier_gst_registrations', 'customer_gst_registrations'] as $regTable) {
                if (Schema::hasTable($regTable) && Schema::hasColumn($regTable, 'state_id')) {
                    $regTables[] = $regTable;
                }
            }

            $docTables = [];
            foreach (['purchase_orders', 'purchase_invoices', 'sales_orders', 'sales_invoices'] as $docTable) {
                if (!Schema::hasTable($docTable)) {
                    continue;
                }
                $stateCols = array_values(array_filter(
                    ['place_of_supply_state_id', 'company_state_id', 'party_state_id'],
                    fn ($col) => Schema::hasColumn($docTable, $col)
                ));
                if (empty($stateCols)) {
                    continue;
                }
                $statusCol = null;
                if (Schema::hasColumn($docTable, 'status')) {
                    $statusCol = 'status';
                } elseif (Schema::hasColumn($docTable, 'payment_status')) {
                    $statusCol = 'payment_status';
                }
                $docTables[$docTable] = [
                    'stateCols' => $stateCols,
                    'statusCol' => $statusCol,
                ];
            }

            return [
                'regTables' => $regTables,
                'docTables' => $docTables,
            ];
        };

        if (!app()->runningUnitTests()) {
            $cacheKey = 'sattva_state_dep_schema:' . md5(DB::getDriverName() . '|' . (string) DB::getDatabaseName());
            return $this->dependencySchemaMemo = Cache::remember($cacheKey, 600, $resolver);
        }

        return $this->dependencySchemaMemo = $resolver();
    }
}
