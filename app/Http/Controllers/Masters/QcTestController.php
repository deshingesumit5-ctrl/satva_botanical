<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\QcTest;
use App\Models\Uom;
use App\Services\AuditService;
use App\Support\CodeGenerator;
use Illuminate\Http\Request;

class QcTestController extends Controller
{
    public function index(Request $request)
    {
        $query = QcTest::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('test_name', "%{$search}%")
                    ->orWhereLike('test_code', "%{$search}%")
                    ->orWhereLike('test_category', "%{$search}%")
                    ->orWhereLike('test_method', "%{$search}%");
            });
        }

        if ($type = $request->input('result_type')) {
            $query->where('result_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $qcTests = $query->latest()->paginate($perPage)->withQueryString();
        $uoms = $request->header('X-Sattva-Master-Fragment') === '1'
            ? collect()
            : Uom::dropdownOptions(false);

        return view('masters.qc-tests.index', compact('qcTests', 'uoms'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateQcTest($request, null);

        if (empty($validated['test_code'])) {
            $validated['test_code'] = CodeGenerator::next(QcTest::class, 'test_code', 'QC-');
        }

        $qcTest = QcTest::create($validated);
        AuditService::log('masters', $qcTest->test_code, 'create', null, $qcTest->toArray(), 'Created QC test');

        return redirect()->route('masters.qc-tests.index')->with('success', "QC Test '{$qcTest->test_name}' created successfully.");
    }

    public function edit(QcTest $qcTest)
    {
        if (request()->wantsJson()) {
            return response()->json($qcTest);
        }
        $existingUomId = $qcTest->uom
            ? Uom::whereRaw('LOWER(TRIM(uom_code)) = ?', [mb_strtolower(trim((string) $qcTest->uom))])->value('id')
            : null;
        $uoms = Uom::dropdownOptions(false, $existingUomId);
        return view('masters.qc-tests.edit', compact('qcTest', 'uoms'));
    }

    public function update(Request $request, QcTest $qcTest)
    {
        $validated = $this->validateQcTest($request, $qcTest);

        $old = $qcTest->toArray();
        $qcTest->update($validated);
        AuditService::log('masters', $qcTest->test_code, 'update', $old, $qcTest->toArray(), 'Updated QC test');

        return redirect()->route('masters.qc-tests.index')->with('success', "QC Test '{$qcTest->test_name}' updated successfully.");
    }

    private function validateQcTest(Request $request, ?QcTest $existing): array
    {
        if ($request->has('name') && !$request->has('test_name')) {
            $request->merge(['test_name' => $request->name]);
        }
        if ($existing === null && $request->has('code') && !$request->has('test_code')) {
            $request->merge(['test_code' => $request->code]);
        }
        if ($request->has('test_code')) {
            $request->merge(['test_code' => trim((string) $request->input('test_code')) ?: null]);
        }
        if ($request->has('test_type') && !$request->has('test_category')) {
            $request->merge(['test_category' => $request->test_type]);
        }
        if (!$request->filled('result_type')) {
            $request->merge(['result_type' => $existing?->result_type ?? 'Numeric']);
        }
        if (!$request->filled('status') && $existing === null) {
            $request->merge(['status' => 'Active']);
        }

        $rules = [
            'test_name' => 'required|string|max:100',
            'test_category' => 'nullable|string|max:50',
            'test_method' => 'nullable|string|max:100',
            'result_type' => 'required|in:Numeric,Text,Pass-Fail,Dropdown',
            'standard_min' => 'nullable|numeric',
            'standard_max' => 'nullable|numeric',
            'uom' => 'nullable|string|max:30',
            'description' => 'nullable|string',
            'status' => 'required|in:Active,Inactive',
        ];
        if ($existing === null) {
            $rules['test_code'] = 'nullable|string|max:30|unique:qc_tests,test_code';
        }

        return $request->validate($rules);
    }

    public function destroy(QcTest $qcTest)
    {
        if ($qcTest->recipeQcTests()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $qcTest->toArray();
            $qcTest->delete();
            AuditService::log('masters', $qcTest->test_code, 'delete', $old, null, 'Deleted QC test');

            return redirect()->route('masters.qc-tests.index')->with('success', "QC test deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(QcTest $qcTest)
    {
        $old = $qcTest->status;
        $qcTest->status = ($qcTest->status === 'Active') ? 'Inactive' : 'Active';
        $qcTest->save();

        AuditService::log('masters', $qcTest->test_code, 'status_change', ['status' => $old], ['status' => $qcTest->status], 'Toggled QC test status');

        return redirect()->back()->with('success', "QC Test '{$qcTest->test_name}' status updated to {$qcTest->status}.");
    }

    public function create()
    {
        return redirect()->back();
    }

    public function show(QcTest $qcTest)
    {
        return view('masters.qc-tests.show', compact('qcTest'));
    }
}
