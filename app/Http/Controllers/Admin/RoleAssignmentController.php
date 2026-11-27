<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserRoleAudit;
use App\Models\UserRoleMapping;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RoleAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['employee.department', 'employee.defaultRole', 'role', 'department', 'roleMappings.role'])
            ->orderBy('name');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('user_id', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn ($eq) => $eq->where('employee_code', 'like', "%{$search}%")->orWhere('employee_name', 'like', "%{$search}%"));
            });
        }

        if ($roleId = $request->input('role_id')) {
            $query->where('role_id', $roleId);
        }

        $users = $query->paginate(15)->withQueryString();
        $allUsers = User::with(['employee.department', 'employee.defaultRole', 'role'])->orderBy('name')->get();
        $roles = Role::with('permissions')->where('status', 'Active')->orderBy('role_name')->get();
        $multiRoleEnabled = (bool) SystemSetting::getVal('allow_multi_role_assignment', false);

        return view('admin.role-assignments.index', compact('users', 'allUsers', 'roles', 'multiRoleEnabled'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id'           => 'required|exists:users,id',
            'role_id'           => 'required|exists:roles,id',
            'effective_from'    => 'nullable|date',
            'effective_to'      => 'nullable|date|after_or_equal:effective_from',
            'assignment_status' => 'required|in:Active,Inactive',
            'is_primary'        => 'nullable|boolean',
            'remarks'           => 'nullable|string|max:500',
        ]);

        $targetUser = User::with('role')->findOrFail($validated['user_id']);
        $newRole = Role::findOrFail($validated['role_id']);

        if ($newRole->status !== 'Active') {
            return back()->with('error', 'Inactive roles cannot be assigned to users.');
        }

        // Prevent privilege escalation: non-Super Admin cannot assign or modify their own role
        if ($targetUser->id === Auth::id() && !Auth::user()->isSuperAdmin()) {
            return back()->with('error', 'You cannot modify your own assigned role.');
        }

        // Prevent removing the last active Super Admin access
        if ($targetUser->isSuperAdmin() && strtolower((string) $newRole->role_code) !== 'super_admin') {
            $otherSuperAdmins = User::where('id', '!=', $targetUser->id)
                ->where('status', 'Active')
                ->whereHas('role', fn ($q) => $q->where('role_code', 'super_admin')->where('status', 'Active'))
                ->count();
            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot change the role of the last active Super Admin.');
            }
        }

        $multiRoleEnabled = (bool) SystemSetting::getVal('allow_multi_role_assignment', false);
        $isPrimary = !$multiRoleEnabled || $request->boolean('is_primary', true);
        $oldRoleId = $targetUser->role_id;

        DB::transaction(function () use ($targetUser, $newRole, $validated, $isPrimary, $oldRoleId) {
            if ($isPrimary) {
                UserRoleMapping::where('user_id', $targetUser->id)
                    ->where('is_primary', true)
                    ->where('assignment_status', 'Active')
                    ->update(['assignment_status' => 'Inactive', 'effective_to' => now()]);

                $targetUser->role_id = $newRole->id;
                $targetUser->updated_by = Auth::id();
                $targetUser->save();
            }

            UserRoleMapping::create([
                'user_id'           => $targetUser->id,
                'role_id'           => $newRole->id,
                'is_primary'        => $isPrimary,
                'effective_from'    => !empty($validated['effective_from']) ? $validated['effective_from'] : now(),
                'effective_to'      => $validated['effective_to'] ?? null,
                'assignment_status' => $validated['assignment_status'],
                'assigned_by'       => Auth::id(),
                'assigned_at'       => now(),
                'remarks'           => $validated['remarks'] ?? null,
            ]);

            UserRoleAudit::create([
                'user_id'     => $targetUser->id,
                'old_role_id' => $oldRoleId,
                'new_role_id' => $newRole->id,
                'action_type' => $oldRoleId ? 'Change' : 'Assign',
                'changed_by'  => Auth::id(),
                'changed_at'  => now(),
                'remarks'     => $validated['remarks'] ?? "Assigned role {$newRole->role_name}",
            ]);

            AuditService::log(
                'admin',
                $targetUser->user_id,
                'assign_role',
                ['role_id' => $oldRoleId],
                ['role_id' => $newRole->id, 'role_name' => $newRole->role_name, 'is_primary' => $isPrimary],
                $validated['remarks'] ?? "Assigned role {$newRole->role_name} to {$targetUser->name}"
            );
        });

        Cache::flush();

        return redirect()->route('admin.role-assignments.index')->with('success', "Role '{$newRole->role_name}' assigned to '{$targetUser->name}'.");
    }

    public function userRoles(Request $request, User $user)
    {
        if ($request->isMethod('post')) {
            $request->merge(['user_id' => $user->id]);
            return $this->store($request);
        }

        $mappings = $user->roleMappings()->with(['role', 'assignedByUser'])->get();
        if ($request->wantsJson()) {
            return response()->json(['user' => $user->load(['employee.department', 'employee.defaultRole', 'role']), 'mappings' => $mappings]);
        }

        return redirect()->route('admin.role-assignments.index', ['search' => $user->username]);
    }
}
