<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\PermissionChangeRequest;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PermissionMatrixController extends Controller
{
    public function index(Request $request)
    {
        PermissionService::ensurePermissionsExist();

        $roles = Role::orderBy('id')->get();
        $defaultRole = $roles->firstWhere('role_code', '!=', 'super_admin') ?? $roles->first();
        $selectedRoleId = $request->input('role_id', $defaultRole?->id);
        $selectedRole = $selectedRoleId ? Role::with('permissions')->find($selectedRoleId) : null;

        $sections = PermissionService::getItemsBySection();
        $actions = PermissionService::getActions();

        if ($selectedRole && in_array(strtolower((string) $selectedRole->role_code), ['super_admin', 'super admin'], true)) {
            $assignedPermissionCodes = Permission::pluck('code')->toArray();
        } else {
            $assignedPermissionCodes = $selectedRole ? $selectedRole->permissions->pluck('code')->toArray() : [];
        }

        // Optional Copy Permissions From preview
        $copyFromRoleId = $request->input('copy_from_role_id');
        if ($copyFromRoleId && $selectedRole && !in_array(strtolower((string) $selectedRole->role_code), ['super_admin', 'super admin'], true)) {
            $source = Role::with('permissions')->find($copyFromRoleId);
            if ($source) {
                $assignedPermissionCodes = in_array(strtolower((string) $source->role_code), ['super_admin', 'super admin'], true)
                    ? Permission::pluck('code')->toArray()
                    : $source->permissions->pluck('code')->toArray();
            }
        }

        $makerCheckerEnabled = (bool) SystemSetting::getVal('enable_role_permission_maker_checker', false);
        $pendingRequests = $makerCheckerEnabled
            ? PermissionChangeRequest::with(['role', 'requester'])->where('status', 'Pending')->orderByDesc('id')->get()
            : collect();

        return view('admin.permissions.index', compact(
            'roles',
            'selectedRole',
            'sections',
            'actions',
            'assignedPermissionCodes',
            'makerCheckerEnabled',
            'pendingRequests',
            'copyFromRoleId'
        ));
    }

    public function save(Request $request)
    {
        $request->validate([
            'role_id'       => 'required|exists:roles,id',
            'permissions'   => 'nullable|array',
            'change_reason' => 'nullable|string|max:500',
        ]);

        $role = Role::findOrFail($request->role_id);

        if (in_array(strtolower((string) $role->role_code), ['super_admin', 'super admin'], true)) {
            return back()->with('warning', 'Super Admin inherently possesses all system permissions.');
        }

        if (Auth::user() && !Auth::user()->isSuperAdmin() && Auth::user()->role_id === $role->id) {
            return back()->with('error', 'You cannot modify permissions of your own assigned role.');
        }

        $permissionCodes = $request->input('permissions', []);
        $codes = PermissionService::normalizePermissionCodes(is_array($permissionCodes) ? $permissionCodes : []);
        $reason = $request->input('change_reason');

        // Maker-checker approval mode (when enabled and actor is not Super Admin)
        if (SystemSetting::getVal('enable_role_permission_maker_checker', false) && Auth::user() && !Auth::user()->isSuperAdmin()) {
            PermissionChangeRequest::create([
                'role_id'               => $role->id,
                'requested_permissions' => $codes,
                'status'                => 'Pending',
                'requested_by'          => Auth::id(),
                'requested_at'          => now(),
                'remarks'               => $reason,
            ]);

            AuditService::log('admin', $role->role_code, 'submit_permission_change', null, ['count' => count($codes)], $reason ?: "Submitted permission change for {$role->role_name}");

            return redirect()->route('admin.permissions.index', ['role_id' => $role->id])
                ->with('info', "Permission changes for {$role->role_name} submitted for checker approval.");
        }

        PermissionService::syncRolePermissions($role, $codes, $reason);

        AuditService::log(
            'admin',
            $role->role_code,
            'update_permissions',
            null,
            ['count' => $role->permissions()->count()],
            $reason ?: "Updated permissions for role {$role->role_name}"
        );

        return redirect()->route('admin.permissions.index', ['role_id' => $role->id])
            ->with('success', "Permissions updated successfully for {$role->role_name}.");
    }

    public function approveChange(PermissionChangeRequest $changeRequest)
    {
        if ($changeRequest->status !== 'Pending') {
            return back()->with('warning', 'This permission change request has already been processed.');
        }

        if ($changeRequest->requested_by === Auth::id() && !Auth::user()->isSuperAdmin()) {
            return back()->with('error', 'Maker-checker control: you cannot approve your own permission change request.');
        }

        $role = $changeRequest->role;
        $codes = is_array($changeRequest->requested_permissions) ? $changeRequest->requested_permissions : [];
        PermissionService::syncRolePermissions($role, $codes, $changeRequest->remarks ?: 'Approved via maker-checker');

        $changeRequest->update([
            'status'      => 'Approved',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        AuditService::log('admin', $role->role_code, 'approve_permission_change', null, ['request_id' => $changeRequest->id, 'count' => count($codes)], "Approved permission change request #{$changeRequest->id}");

        return redirect()->route('admin.permissions.index', ['role_id' => $role->id])
            ->with('success', "Approved and applied permission changes for {$role->role_name}.");
    }

    public function rejectChange(Request $request, PermissionChangeRequest $changeRequest)
    {
        if ($changeRequest->status !== 'Pending') {
            return back()->with('warning', 'This permission change request has already been processed.');
        }

        $request->validate(['remarks' => 'required|string|max:500']);

        $changeRequest->update([
            'status'      => 'Rejected',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'remarks'     => $request->input('remarks'),
        ]);

        AuditService::log('admin', $changeRequest->role->role_code, 'reject_permission_change', null, ['request_id' => $changeRequest->id], $request->input('remarks'));

        return redirect()->route('admin.permissions.index', ['role_id' => $changeRequest->role_id])
            ->with('success', "Rejected permission change request #{$changeRequest->id}.");
    }
}
