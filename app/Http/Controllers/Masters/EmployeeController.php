<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Plant;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $query = Employee::with(['department', 'plant', 'defaultRole', 'user']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('employee_code', "%{$search}%")
                    ->orWhereLike('employee_name', "%{$search}%")
                    ->orWhereLike('designation', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('mobile', "%{$search}%")
                    ->orWhereHas('department', fn ($dq) => $dq->whereLike('name', "%{$search}%"))
                    ->orWhereHas('plant', fn ($pq) => $pq->whereLike('name', "%{$search}%"));
            });
        }

        if ($departmentId = $request->input('department_id')) {
            $query->where('department_id', $departmentId);
        }

        if ($plantId = $request->input('plant_id')) {
            $query->where('plant_id', $plantId);
        }

        if ($status = $request->input('employment_status')) {
            $query->where('employment_status', $status);
        }

        $perPage = (int) $request->input('per_page', 15);
        $employees = $query->latest()->paginate($perPage)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $departments = $isFragment ? collect() : Department::where('status', 'Active')->orderBy('name')->get();
        $plants = $isFragment ? collect() : Plant::where('status', 'Active')->orderBy('name')->get();

        return view('masters.employees.index', compact('employees', 'departments', 'plants'));
    }

    public function create()
    {
        $departments = Department::where('status', 'Active')->orderBy('name')->get();
        $plants = Plant::where('status', 'Active')->orderBy('name')->get();
        $roles = Role::where('status', 'Active')->orderBy('role_name')->get();
        $nextCode = $this->generateNextEmployeeCode();

        return view('masters.employees.create', compact('departments', 'plants', 'roles', 'nextCode'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_code'     => ['nullable', 'string', 'max:30', Rule::unique('employees', 'employee_code')->whereNull('deleted_at')],
            'employee_name'     => 'required|string|max:120',
            'department_id'     => 'nullable|exists:departments,id',
            'plant_id'          => 'nullable|exists:plants,id',
            'designation'       => 'nullable|string|max:100',
            'default_role_id'   => 'nullable|exists:roles,id',
            'mobile'            => 'nullable|digits:10',
            'email'             => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')->whereNull('deleted_at')],
            'joining_date'      => 'nullable|date',
            'employment_status' => 'required|in:Active,Inactive,Resigned',
            'remarks'           => 'nullable|string',
        ]);

        if (empty(trim((string) ($validated['employee_code'] ?? '')))) {
            $validated['employee_code'] = $this->generateNextEmployeeCode();
        } else {
            $validated['employee_code'] = strtoupper(trim($validated['employee_code']));
        }

        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        $employee = Employee::create($validated);
        AuditService::log('masters', $employee->employee_code, 'create_employee', null, $employee->toArray(), 'Created employee record');

        return redirect()->route('masters.employees.index')->with('success', "Employee '{$employee->employee_name}' ({$employee->employee_code}) created successfully.");
    }

    public function show(Employee $employee)
    {
        $employee->load(['department', 'plant', 'defaultRole', 'user.role', 'createdByUser', 'updatedByUser']);
        return view('masters.employees.show', compact('employee'));
    }

    public function edit(Employee $employee)
    {
        $departments = Department::where('status', 'Active')->orWhere('id', $employee->department_id)->orderBy('name')->get();
        $plants = Plant::where('status', 'Active')->orWhere('id', $employee->plant_id)->orderBy('name')->get();
        $roles = Role::where('status', 'Active')->orWhere('id', $employee->default_role_id)->orderBy('role_name')->get();

        return view('masters.employees.edit', compact('employee', 'departments', 'plants', 'roles'));
    }

    public function update(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'employee_name'     => 'required|string|max:120',
            'department_id'     => 'nullable|exists:departments,id',
            'plant_id'          => 'nullable|exists:plants,id',
            'designation'       => 'nullable|string|max:100',
            'default_role_id'   => 'nullable|exists:roles,id',
            'mobile'            => 'nullable|digits:10',
            'email'             => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')->ignore($employee->id)->whereNull('deleted_at')],
            'joining_date'      => 'nullable|date',
            'employment_status' => 'required|in:Active,Inactive,Resigned',
            'remarks'           => 'nullable|string',
        ]);

        // Employee Code is immutable after creation
        $validated['updated_by'] = Auth::id();
        $old = $employee->toArray();
        $oldStatus = $employee->employment_status;

        $employee->update($validated);
        AuditService::log('masters', $employee->employee_code, 'update_employee', $old, $employee->fresh()->toArray(), 'Updated employee record');

        $extraNote = $this->handleEmploymentExitAccessReview($employee, $oldStatus);

        return redirect()->route('masters.employees.index')->with('success', trim("Employee '{$employee->employee_name}' updated successfully. {$extraNote}"));
    }

    public function toggleStatus(Employee $employee)
    {
        $oldStatus = $employee->employment_status;
        $employee->employment_status = ($employee->employment_status === 'Active') ? 'Inactive' : 'Active';
        $employee->updated_by = Auth::id();
        $employee->save();

        AuditService::log('masters', $employee->employee_code, 'status_change_employee', ['employment_status' => $oldStatus], ['employment_status' => $employee->employment_status], 'Toggled employee employment status');

        $extraNote = $this->handleEmploymentExitAccessReview($employee, $oldStatus);

        return redirect()->back()->with('success', trim("Employee '{$employee->employee_name}' status updated to {$employee->employment_status}. {$extraNote}"));
    }

    public function destroy(Employee $employee)
    {
        if ($employee->user()->exists()) {
            return back()->with('error', 'This employee is linked to a User Master login account and cannot be deleted. You can mark the employee Inactive or Resigned.');
        }

        $old = $employee->toArray();
        $code = $employee->employee_code;
        $employee->delete();
        AuditService::log('masters', $code, 'delete_employee', $old, null, 'Deleted employee record');

        return redirect()->route('masters.employees.index')->with('success', 'Employee deleted successfully.');
    }

    /**
     * JSON endpoint: Fetch Active employees eligible for User Master account creation.
     */
    public function eligibleForUser(Request $request)
    {
        $includeEmployeeId = $request->integer('include_employee_id');

        $employees = Employee::with(['department', 'plant', 'defaultRole'])
            ->where('employment_status', 'Active')
            ->where(function ($q) use ($includeEmployeeId) {
                $q->whereDoesntHave('user');
                if ($includeEmployeeId) {
                    $q->orWhere('id', $includeEmployeeId);
                }
            })
            ->orderBy('employee_name')
            ->get()
            ->map(function (Employee $emp) {
                return [
                    'id'                => $emp->id,
                    'employee_code'     => $emp->employee_code,
                    'employee_name'     => $emp->employee_name,
                    'department_id'     => $emp->department_id,
                    'department_name'   => $emp->department?->name ?? '',
                    'plant_id'          => $emp->plant_id,
                    'plant_name'        => $emp->plant?->name ?? '',
                    'designation'       => $emp->designation ?? '',
                    'default_role_id'   => $emp->default_role_id,
                    'default_role_name' => $emp->defaultRole?->role_name ?? '',
                    'mobile'            => $emp->mobile ?? '',
                    'email'             => $emp->email ?? '',
                ];
            });

        return response()->json(['data' => $employees]);
    }

    public function export(Request $request)
    {
        $employees = Employee::with(['department', 'plant', 'defaultRole', 'user'])->orderBy('employee_code')->get();
        $filename = 'employees_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($employees) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee Code', 'Employee Name', 'Department', 'Plant', 'Designation', 'Default Role', 'Mobile', 'Email', 'Joining Date', 'Status', 'Linked Username']);
            foreach ($employees as $emp) {
                fputcsv($out, [
                    $emp->employee_code,
                    $emp->employee_name,
                    $emp->department?->name ?? '-',
                    $emp->plant?->name ?? '-',
                    $emp->designation ?? '-',
                    $emp->defaultRole?->role_name ?? '-',
                    $emp->mobile ?? '-',
                    $emp->email ?? '-',
                    $emp->joining_date?->format('Y-m-d') ?? '-',
                    $emp->employment_status,
                    $emp->user?->username ?? 'Not Created',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    protected function handleEmploymentExitAccessReview(Employee $employee, string $oldStatus): string
    {
        if ($oldStatus === 'Active' && in_array($employee->employment_status, ['Inactive', 'Resigned'], true)) {
            $linkedUser = $employee->user;
            if ($linkedUser) {
                if (SystemSetting::getVal('auto_deactivate_user_on_employee_exit', true) && !$linkedUser->isSuperAdmin()) {
                    $linkedUser->update([
                        'status'      => 'Inactive',
                        'user_status' => 'Inactive',
                        'updated_by'  => Auth::id(),
                    ]);
                    if (Schema::hasTable('sessions')) {
                        DB::table('sessions')->where('user_id', $linkedUser->id)->delete();
                    }
                    AuditService::log('admin', $linkedUser->user_id, 'auto_deactivate_on_employee_exit', ['status' => 'Active'], ['status' => 'Inactive'], "Auto-deactivated linked user when employee {$employee->employee_code} became {$employee->employment_status}");
                    return "Linked user '{$linkedUser->username}' was deactivated automatically.";
                }

                AuditService::log('admin', $linkedUser->user_id, 'access_review_required', null, ['employee_status' => $employee->employment_status], "Employee {$employee->employee_code} marked {$employee->employment_status}; user access review required.");
                return "Linked user '{$linkedUser->username}' flagged for access review.";
            }
        }
        return '';
    }

    protected function generateNextEmployeeCode(): string
    {
        $existing = Employee::withTrashed()
            ->pluck('employee_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->flip()
            ->all();

        $num = 1;
        do {
            $candidate = 'EMP-' . str_pad((string) $num, 4, '0', STR_PAD_LEFT);
            $num++;
        } while (isset($existing[$candidate]));

        return $candidate;
    }
}
