<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserRoleMapping;
use App\Services\AuditService;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $query = Role::withCount(['users', 'permissions']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('role_name', "%{$search}%")
                    ->orWhereLike('role_code', "%{$search}%")
                    ->orWhereLike('description', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($category = $request->input('role_category')) {
            $query->where('role_category', $category);
        }

        $roles = $query->paginate(15)->withQueryString();

        return view('admin.roles.index', compact('roles'));
    }

    public function create()
    {
        PermissionService::ensurePermissionsExist();

        $sections = PermissionService::getItemsBySection();
        $actions = PermissionService::getActions();
        $assignedPermissionCodes = [];
        $existingRoles = Role::where('status', 'Active')->orderBy('role_name')->get();

        return view('admin.roles.create', compact('sections', 'actions', 'assignedPermissionCodes', 'existingRoles'));
    }

    public function store(Request $request)
    {
        if ($request->has('name') && !$request->has('role_name')) {
            $request->merge(['role_name' => $request->input('name')]);
        }
        if ($request->has('code') && !$request->has('role_code')) {
            $request->merge(['role_code' => $request->input('code')]);
        }
        if (!$request->has('status')) {
            $request->merge(['status' => 'Active']);
        }

        $validated = $request->validate([
            'role_name'          => 'required|string|max:100|unique:roles,role_name',
            'role_code'          => 'nullable|string|max:50|unique:roles,role_code',
            'description'        => 'nullable|string',
            'role_category'      => 'nullable|in:Administrative,Departmental,Custom',
            'copy_from_role_id'  => 'nullable|exists:roles,id',
            'status'             => 'required|in:Active,Inactive',
            'permissions'        => 'nullable|array',
        ]);

        if (empty($validated['role_code'])) {
            $baseCode = Str::snake(strtolower($validated['role_name']));
            $code = $baseCode;
            $counter = 1;
            while (Role::where('role_code', $code)->exists()) {
                $code = $baseCode . '_' . $counter++;
            }
            $validated['role_code'] = $code;
        }

        $roleData = collect($validated)->only(['role_name', 'role_code', 'description', 'role_category', 'status'])->toArray();
        $roleData['role_category'] = $roleData['role_category'] ?? 'Departmental';
        $roleData['created_by'] = Auth::id();
        $roleData['updated_by'] = Auth::id();

        $role = Role::create($roleData);

        $permissionCodes = $request->input('permissions', []);
        if ((!is_array($permissionCodes) || count($permissionCodes) === 0) && !empty($validated['copy_from_role_id'])) {
            $sourceRole = Role::with('permissions')->find($validated['copy_from_role_id']);
            $permissionCodes = $sourceRole ? $sourceRole->permissions->pluck('code')->toArray() : [];
        }

        PermissionService::syncRolePermissions($role, is_array($permissionCodes) ? $permissionCodes : [], 'Initial role creation');

        AuditService::log('admin', $role->role_code, 'create_role', null, $role->toArray(), 'Created security role with module permissions');

        return redirect()->route('admin.roles.index')->with('success', "Role '{$role->role_name}' created successfully.");
    }

    public function edit(Role $role)
    {
        if (request()->wantsJson()) {
            return response()->json($role->load('permissions'));
        }

        PermissionService::ensurePermissionsExist();

        $sections = PermissionService::getItemsBySection();
        $actions = PermissionService::getActions();

        if (in_array(strtolower((string) $role->role_code), ['super_admin', 'super admin'], true)) {
            $assignedPermissionCodes = Permission::pluck('code')->toArray();
        } else {
            $assignedPermissionCodes = $role->permissions()->pluck('code')->toArray();
        }

        return view('admin.roles.edit', compact('role', 'sections', 'actions', 'assignedPermissionCodes'));
    }

    public function update(Request $request, Role $role)
    {
        if ($request->has('name') && !$request->has('role_name')) {
            $request->merge(['role_name' => $request->input('name')]);
        }
        if ($request->has('code') && !$request->has('role_code')) {
            $request->merge(['role_code' => $request->input('code')]);
        }
        if (!$request->has('status')) {
            $request->merge(['status' => $role->status ?? 'Active']);
        }

        $validated = $request->validate([
            'role_name'     => ['required', 'string', 'max:100', Rule::unique('roles', 'role_name')->ignore($role->id)],
            'role_code'     => ['nullable', 'string', 'max:50', Rule::unique('roles', 'role_code')->ignore($role->id)],
            'description'   => 'nullable|string',
            'role_category' => 'nullable|in:Administrative,Departmental,Custom',
            'status'        => 'required|in:Active,Inactive',
            'permissions'   => 'nullable|array',
        ]);

        $isSuperAdminRole = $role->is_system_role || in_array(strtolower((string) $role->role_code), ['super_admin', 'super admin'], true);
        if ($isSuperAdminRole && $validated['status'] !== 'Active') {
            return back()->withInput()->with('error', 'Super Admin system role cannot be deactivated.');
        }

        // Prevent non-Super Admin from modifying permissions of their own active role
        if (Auth::user() && !Auth::user()->isSuperAdmin() && Auth::user()->role_id === $role->id && ($request->has('permissions') || $request->has('permissions_submitted'))) {
            return back()->withInput()->with('error', 'You cannot modify permissions of your own assigned role.');
        }

        if (empty($validated['role_code'])) {
            unset($validated['role_code']);
        }

        $old = $role->toArray();
        $roleData = collect($validated)->only(['role_name', 'role_code', 'description', 'role_category', 'status'])->toArray();
        $roleData['updated_by'] = Auth::id();
        $role->update($roleData);

        if (($request->has('permissions') || $request->has('permissions_submitted')) && !$isSuperAdminRole) {
            $permissionCodes = $request->input('permissions', []);
            PermissionService::syncRolePermissions($role, is_array($permissionCodes) ? $permissionCodes : [], 'Updated via Role Master');
        } else {
            Cache::flush();
        }

        AuditService::log('admin', $role->role_code, 'update_role', $old, $role->toArray(), 'Updated role and permissions');

        return redirect()->route('admin.roles.index')->with('success', "Role '{$role->role_name}' updated successfully.");
    }

    public function duplicate(Role $role)
    {
        $baseName = $role->role_name . ' Copy';
        $name = $baseName;
        $counter = 1;
        while (Role::where('role_name', $name)->exists()) {
            $name = $baseName . ' ' . $counter++;
        }

        $baseCode = Str::snake(strtolower($name));
        $code = $baseCode;
        $c = 1;
        while (Role::where('role_code', $code)->exists()) {
            $code = $baseCode . '_' . $c++;
        }

        $newRole = Role::create([
            'role_code'      => $code,
            'role_name'      => $name,
            'description'    => $role->description,
            'role_category'  => $role->role_category ?? 'Custom',
            'is_system_role' => false,
            'status'         => 'Active',
            'created_by'     => Auth::id(),
            'updated_by'     => Auth::id(),
        ]);

        $codes = in_array(strtolower((string) $role->role_code), ['super_admin', 'super admin'], true)
            ? Permission::pluck('code')->toArray()
            : $role->permissions()->pluck('code')->toArray();

        PermissionService::syncRolePermissions($newRole, $codes, "Duplicated from role {$role->role_name}");
        AuditService::log('admin', $newRole->role_code, 'duplicate_role', ['source_role_id' => $role->id], $newRole->toArray(), "Duplicated role from {$role->role_name}");

        return redirect()->route('admin.roles.edit', $newRole)->with('success', "Role '{$newRole->role_name}' duplicated from '{$role->role_name}'. Review and adjust permissions as needed.");
    }

    public function destroy(Role $role)
    {
        if ($role->is_system_role || in_array(strtolower((string) $role->role_code), ['super_admin', 'super admin'], true)) {
            return back()->with('error', "Super Admin role cannot be deleted.");
        }

        if ($role->users()->exists() || UserRoleMapping::where('role_id', $role->id)->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $code = $role->role_code;
            $old = $role->toArray();
            $role->permissions()->detach();
            $role->delete();
            Cache::flush();
            AuditService::log('admin', $code, 'delete_role', $old, null, 'Deleted role');

            return redirect()->route('admin.roles.index')->with('success', "Role deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function show(Role $role)
    {
        $role->loadCount(['permissions', 'users']);
        $role->load('permissions');
        return view('admin.roles.show', compact('role'));
    }
}
