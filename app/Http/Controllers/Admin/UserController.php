<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAudit;
use App\Models\UserRoleMapping;
use App\Services\AuditService;
use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['employee.department', 'employee.defaultRole', 'role', 'department', 'plant']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('username', "%{$search}%")
                    ->orWhereLike('user_id', "%{$search}%")
                    ->orWhereHas('employee', fn ($eq) => $eq->whereLike('employee_code', "%{$search}%")->orWhereLike('employee_name', "%{$search}%"));
            });
        }

        if ($roleId = $request->input('role_id')) {
            $query->where('role_id', $roleId);
        }

        if ($status = $request->input('status')) {
            if (in_array($status, ['Pending Setup', 'Locked'], true)) {
                $query->where('user_status', $status);
            } else {
                $query->where(function ($q) use ($status) {
                    $q->where('user_status', $status)
                      ->orWhere(function ($sub) use ($status) {
                          $sub->where(fn ($n) => $n->whereNull('user_status')->orWhere('user_status', ''))
                              ->where('status', $status);
                      });
                });
            }
        }

        $perPage = (int) $request->input('per_page', 10);
        $users = $query->latest()->paginate($perPage)->withQueryString();
        $roles = Role::where('status', 'Active')->get();
        $plants = Plant::where('status', 'Active')->get();
        $departments = Department::where('status', 'Active')->get();

        return view('admin.users.index', compact('users', 'roles', 'plants', 'departments'));
    }

    public function create()
    {
        $roles = Role::where('status', 'Active')->orderBy('role_name')->get();
        $plants = Plant::where('status', 'Active')->orderBy('name')->get();
        $departments = Department::where('status', 'Active')->orderBy('name')->get();
        $eligibleEmployees = Employee::with(['department', 'plant', 'defaultRole'])
            ->where('employment_status', 'Active')
            ->whereDoesntHave('user')
            ->orderBy('employee_name')
            ->get();

        return view('admin.users.create', compact('roles', 'plants', 'departments', 'eligibleEmployees'));
    }

    public function store(Request $request)
    {
        // Support selecting an Employee from Employee Master: auto-fill details if omitted
        $employee = null;
        if ($request->filled('employee_id')) {
            $employee = Employee::with(['department', 'plant', 'defaultRole'])->find($request->input('employee_id'));
            if ($employee) {
                $merge = [];
                if (!$request->filled('name')) {
                    $merge['name'] = $employee->employee_name;
                }
                if (!$request->filled('employee_code')) {
                    $merge['employee_code'] = $employee->employee_code;
                }
                if (!$request->filled('email') && $employee->email) {
                    $merge['email'] = $employee->email;
                }
                if (!$request->filled('mobile') && $employee->mobile) {
                    $merge['mobile'] = $employee->mobile;
                }
                if (!$request->filled('department_id') && $employee->department_id) {
                    $merge['department_id'] = $employee->department_id;
                }
                if (!$request->filled('plant_id') && $employee->plant_id) {
                    $merge['plant_id'] = $employee->plant_id;
                }
                if (!$request->filled('role_id') && $employee->default_role_id) {
                    $merge['role_id'] = $employee->default_role_id;
                }
                if (!empty($merge)) {
                    $request->merge($merge);
                }
            }
        }

        $validated = $request->validate([
            'employee_id'   => ['nullable', 'exists:employees,id', Rule::unique('users', 'employee_id')->whereNull('deleted_at')],
            'name'          => 'required|string|max:100',
            'employee_code' => 'nullable|string|max:30|unique:users,user_id',
            'email'         => 'required|email|max:255|unique:users,email',
            'username'      => 'required|string|max:50|unique:users,username',
            'password'      => 'required|string|min:8|confirmed',
            'mobile'        => 'nullable|digits:10',
            'role_id'       => 'required|exists:roles,id',
            'department_id' => 'nullable|exists:departments,id',
            'plant_id'      => 'nullable|exists:plants,id',
            'status'        => 'required|in:Active,Inactive,Pending Setup,Locked',
            'profile_image' => 'nullable|image|max:2048',
        ]);

        if ($employee && $employee->employment_status !== 'Active') {
            return back()->withInput()->withErrors(['employee_id' => 'Only Active employees can be linked to new login accounts.']);
        }

        $selectedRole = Role::findOrFail($validated['role_id']);
        if ($selectedRole->status !== 'Active') {
            return back()->withInput()->withErrors(['role_id' => 'Inactive roles cannot be assigned to users.']);
        }

        $userStatus = $validated['status'];
        $validated['user_status'] = $userStatus;
        $validated['status'] = ($userStatus === 'Active') ? 'Active' : 'Inactive';
        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        if (!empty($validated['employee_code'])) {
            $validated['user_id'] = $validated['employee_code'];
        } elseif ($employee) {
            $validated['user_id'] = $employee->employee_code;
        } else {
            $nextNum = User::withTrashed()->count() + 1;
            $userId = 'USR-' . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
            while (User::withTrashed()->where('user_id', $userId)->exists()) {
                $nextNum++;
                $userId = 'USR-' . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
            }
            $validated['user_id'] = $userId;
        }
        unset($validated['employee_code']);

        if ($request->hasFile('profile_image')) {
            $validated['profile_image'] = MediaStorage::store($request->file('profile_image'), 'profiles');
        }

        $user = DB::transaction(function () use ($validated, $employee) {
            $user = User::create($validated);

            UserRoleMapping::create([
                'user_id'           => $user->id,
                'role_id'           => $user->role_id,
                'is_primary'        => true,
                'effective_from'    => now(),
                'assignment_status' => $user->status === 'Active' ? 'Active' : 'Inactive',
                'assigned_by'       => Auth::id(),
                'assigned_at'       => now(),
                'remarks'           => $employee ? "Initial role assignment (Employee {$employee->employee_code})" : 'Initial user creation role assignment',
            ]);

            UserRoleAudit::create([
                'user_id'     => $user->id,
                'old_role_id' => null,
                'new_role_id' => $user->role_id,
                'action_type' => 'Assign',
                'changed_by'  => Auth::id(),
                'changed_at'  => now(),
                'remarks'     => 'Initial role assigned during user creation',
            ]);

            AuditService::log('admin', $user->user_id, 'create_user', null, $user->only(['employee_id', 'name', 'email', 'username', 'role_id', 'user_status']), 'Created system user');
            return $user;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "User '{$user->name}' created successfully with ID {$user->user_id}.",
                'data'    => $user,
            ]);
        }

        return redirect()->route('admin.users.index')->with('success', "User '{$user->name}' created successfully with ID {$user->user_id}.");
    }

    public function edit(User $user)
    {
        if (request()->wantsJson()) {
            return response()->json($user->load('employee'));
        }
        $roles = Role::where('status', 'Active')->orWhere('id', $user->role_id)->orderBy('role_name')->get();
        $plants = Plant::where('status', 'Active')->orderBy('name')->get();
        $departments = Department::where('status', 'Active')->orderBy('name')->get();
        $eligibleEmployees = Employee::with(['department', 'plant', 'defaultRole'])
            ->where(function ($q) use ($user) {
                $q->where('employment_status', 'Active')->whereDoesntHave('user');
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            })
            ->orderBy('employee_name')
            ->get();

        return view('admin.users.edit', compact('user', 'roles', 'plants', 'departments', 'eligibleEmployees'));
    }

    public function update(Request $request, User $user)
    {
        if (trim((string) $request->input('password', '')) === '') {
            $request->merge(['password' => null, 'password_confirmation' => null]);
        }

        $passwordRule = $request->has('password_confirmation')
            ? 'nullable|string|min:8|confirmed'
            : 'nullable|string|min:8';

        $validated = $request->validate([
            'employee_id'   => ['nullable', 'exists:employees,id', Rule::unique('users', 'employee_id')->ignore($user->id)->whereNull('deleted_at')],
            'name'          => 'required|string|max:100',
            'employee_code' => ['nullable', 'string', 'max:30', Rule::unique('users', 'user_id')->ignore($user->id)],
            'email'         => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'mobile'        => 'nullable|digits:10',
            'password'      => $passwordRule,
            'role_id'       => 'required|exists:roles,id',
            'department_id' => 'nullable|exists:departments,id',
            'plant_id'      => 'nullable|exists:plants,id',
            'status'        => 'required|in:Active,Inactive,Pending Setup,Locked',
            'profile_image' => 'nullable|image|max:2048',
        ]);

        // Prevent non-Super Admin from modifying their own role
        if ($user->id === Auth::id() && (int) $validated['role_id'] !== (int) $user->role_id && !Auth::user()->isSuperAdmin()) {
            return back()->withInput()->with('error', 'You cannot modify your own assigned role.');
        }

        // Prevent removing/deactivating the last active Super Admin
        $newRole = Role::findOrFail($validated['role_id']);
        if ($newRole->status !== 'Active' && (int) $newRole->id !== (int) $user->role_id) {
            return back()->withInput()->withErrors(['role_id' => 'Inactive roles cannot be assigned to users.']);
        }
        if ($user->isSuperAdmin() && (strtolower((string) $newRole->role_code) !== 'super_admin' || $validated['status'] !== 'Active')) {
            $otherSuperAdmins = User::where('id', '!=', $user->id)
                ->where('status', 'Active')
                ->whereHas('role', fn ($q) => $q->where('role_code', 'super_admin')->where('status', 'Active'))
                ->count();
            if ($otherSuperAdmins === 0) {
                return back()->withInput()->with('error', 'Cannot deactivate or downgrade the last active Super Admin account.');
            }
        }

        $userStatus = $validated['status'];
        $validated['user_status'] = $userStatus;
        $validated['status'] = ($userStatus === 'Active') ? 'Active' : 'Inactive';
        $validated['updated_by'] = Auth::id();

        if (!empty($validated['employee_code'])) {
            $validated['user_id'] = $validated['employee_code'];
        }
        unset($validated['employee_code']);

        if ($request->hasFile('profile_image')) {
            $validated['profile_image'] = MediaStorage::store($request->file('profile_image'), 'profiles');
        }

        if ($request->filled('password')) {
            $validated['password'] = $request->input('password');
        } else {
            unset($validated['password']);
        }

        unset($validated['username']);

        $oldRoleId = $user->role_id;
        $old = $user->only(['employee_id', 'name', 'email', 'mobile', 'role_id', 'department_id', 'plant_id', 'status', 'user_status']);

        DB::transaction(function () use ($user, $validated, $oldRoleId) {
            $user->update($validated);

            if ((int) $oldRoleId !== (int) $user->role_id) {
                UserRoleMapping::where('user_id', $user->id)
                    ->where('is_primary', true)
                    ->where('assignment_status', 'Active')
                    ->update(['assignment_status' => 'Inactive', 'effective_to' => now()]);

                UserRoleMapping::create([
                    'user_id'           => $user->id,
                    'role_id'           => $user->role_id,
                    'is_primary'        => true,
                    'effective_from'    => now(),
                    'assignment_status' => $user->status === 'Active' ? 'Active' : 'Inactive',
                    'assigned_by'       => Auth::id(),
                    'assigned_at'       => now(),
                    'remarks'           => 'Updated via User Master',
                ]);

                UserRoleAudit::create([
                    'user_id'     => $user->id,
                    'old_role_id' => $oldRoleId,
                    'new_role_id' => $user->role_id,
                    'action_type' => 'Change',
                    'changed_by'  => Auth::id(),
                    'changed_at'  => now(),
                    'remarks'     => 'Role updated via User Master',
                ]);
            }
        });

        if ($user->status !== 'Active' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        Cache::flush();

        AuditService::log('admin', $user->user_id, 'update_user', $old, $user->only(['employee_id', 'name', 'email', 'mobile', 'role_id', 'department_id', 'plant_id', 'status', 'user_status']), 'Updated user details');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "User '{$user->name}' updated successfully.",
                'data'    => $user->fresh(['employee', 'role', 'plant', 'department']),
            ]);
        }

        return redirect()->route('admin.users.index')->with('success', "User '{$user->name}' updated successfully.");
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', "You cannot delete your own account.");
        }

        if ($user->user_id === 'USR-0001' || $user->isSuperAdmin()) {
            return back()->with('error', "Super Admin account cannot be deleted.");
        }

        try {
            $userCode = $user->user_id;
            $user->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            AuditService::log('admin', $userCode, 'delete_user', null, null, 'Deleted user account');

            return redirect()->route('admin.users.index')->with('success', "User account deleted.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', "You cannot deactivate your own account.");
        }

        if ($user->isSuperAdmin() && $user->status === 'Active') {
            $otherSuperAdmins = User::where('id', '!=', $user->id)
                ->where('status', 'Active')
                ->whereHas('role', fn ($q) => $q->where('role_code', 'super_admin')->where('status', 'Active'))
                ->count();
            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot deactivate the last active Super Admin account.');
            }
        }

        $old = $user->status;
        $user->status = ($user->status === 'Active') ? 'Inactive' : 'Active';
        $user->user_status = $user->status;
        $user->updated_by = Auth::id();
        $user->save();

        if ($user->status !== 'Active' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        AuditService::log('admin', $user->user_id, 'toggle_user_status', ['status' => $old], ['status' => $user->status], 'Toggled user status');

        return redirect()->back()->with('success', "User '{$user->name}' status updated to {$user->status}.");
    }

    public function resetPassword(Request $request, User $user)
    {
        $newPassword = Str::random(10) . '@1';
        $user->password = $newPassword;
        $user->updated_by = Auth::id();
        $user->save();

        AuditService::log('admin', $user->user_id, 'reset_password', null, null, 'Admin reset user password');

        return redirect()->back()->with('success', "Password for {$user->username} has been reset to: {$newPassword} (Please copy this immediately).");
    }

    public function show(User $user)
    {
        $user->load(['employee.department', 'role', 'plant', 'department']);
        return view('admin.users.show', compact('user'));
    }
}
