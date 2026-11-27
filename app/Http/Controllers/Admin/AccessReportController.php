<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Role;
use App\Models\RolePermissionAudit;
use App\Models\User;
use App\Models\UserLoginAudit;
use App\Models\UserRoleAudit;
use App\Services\PermissionService;
use Illuminate\Http\Request;

class AccessReportController extends Controller
{
    public function userAccess(Request $request)
    {
        $query = User::with(['employee.department', 'employee.defaultRole', 'role.permissions', 'department', 'activeRoleMappings.role']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('user_id', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn ($eq) => $eq->where('employee_code', 'like', "%{$search}%"));
            });
        }

        if ($roleId = $request->input('role_id')) {
            $query->where('role_id', $roleId);
        }

        if ($departmentId = $request->input('department_id')) {
            $query->where('department_id', $departmentId);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($request->input('export') === 'csv') {
            $all = $query->orderBy('name')->get();
            return response()->streamDownload(function () use ($all) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['User ID', 'Username', 'Employee Code', 'Employee Name', 'Department', 'Designation', 'Assigned Role', 'Status', 'Last Login', 'Effective Permission Count']);
                foreach ($all as $u) {
                    $permCount = $u->isSuperAdmin() ? 'All' : ($u->role?->permissions->count() ?? 0);
                    fputcsv($out, [
                        $u->user_id,
                        $u->username,
                        $u->employee?->employee_code ?? $u->user_id,
                        $u->employee?->employee_name ?? $u->name,
                        $u->employee?->department?->name ?? $u->department?->name ?? '-',
                        $u->employee?->designation ?? '-',
                        $u->role?->role_name ?? '-',
                        $u->user_status ?: $u->status,
                        $u->last_login_at?->format('Y-m-d H:i:s') ?? '-',
                        $permCount,
                    ]);
                }
                fclose($out);
            }, 'user_access_report_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv']);
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();
        $roles = Role::orderBy('role_name')->get();
        $departments = Department::orderBy('name')->get();
        $sections = PermissionService::getItemsBySection();

        return view('admin.reports.user-access', compact('users', 'roles', 'departments', 'sections'));
    }

    public function rolePermissions(Request $request)
    {
        $roles = Role::withCount('users')->with('permissions')->orderBy('role_name')->get();
        $selectedRoleId = $request->input('role_id', $roles->first()?->id);
        $selectedRole = $selectedRoleId ? $roles->firstWhere('id', (int) $selectedRoleId) : null;
        $sections = PermissionService::getItemsBySection();
        $actions = PermissionService::getActions();

        if ($request->input('export') === 'csv' && $selectedRole) {
            $assigned = $selectedRole->is_system_role || strtolower((string) $selectedRole->role_code) === 'super_admin'
                ? collect(PermissionService::getItems())->flatMap(fn ($i) => array_map(fn ($a) => "{$i['key']}.{$a}", $i['actions']))->all()
                : $selectedRole->permissions->pluck('code')->all();
            $assignedSet = array_flip($assigned);

            return response()->streamDownload(function () use ($selectedRole, $sections, $assignedSet) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Role Code', 'Role Name', 'Section', 'Menu / Screen', 'Supported Actions', 'Allowed Actions']);
                foreach ($sections as $sectionName => $items) {
                    foreach ($items as $item) {
                        $allowed = array_values(array_filter($item['actions'], fn ($a) => isset($assignedSet["{$item['key']}.{$a}"])));
                        fputcsv($out, [
                            $selectedRole->role_code,
                            $selectedRole->role_name,
                            $sectionName,
                            $item['label'],
                            implode(', ', $item['actions']),
                            implode(', ', $allowed) ?: 'None',
                        ]);
                    }
                }
                fclose($out);
            }, 'role_permission_report_' . $selectedRole->role_code . '_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv']);
        }

        return view('admin.reports.role-permissions', compact('roles', 'selectedRole', 'sections', 'actions'));
    }

    public function accessAudit(Request $request)
    {
        $tab = $request->input('tab', 'permissions');

        $permQuery = RolePermissionAudit::with(['role', 'changedByUser'])->orderByDesc('changed_at')->orderByDesc('id');
        $roleQuery = UserRoleAudit::with(['user', 'oldRole', 'newRole', 'changedByUser'])->orderByDesc('changed_at')->orderByDesc('id');
        $loginQuery = UserLoginAudit::with('user')->orderByDesc('login_time')->orderByDesc('id');

        if ($userId = $request->input('user_id')) {
            $permQuery->where('changed_by', $userId);
            $roleQuery->where(fn ($q) => $q->where('user_id', $userId)->orWhere('changed_by', $userId));
            $loginQuery->where('user_id', $userId);
        }

        if ($roleId = $request->input('role_id')) {
            $permQuery->where('role_id', $roleId);
            $roleQuery->where(fn ($q) => $q->where('old_role_id', $roleId)->orWhere('new_role_id', $roleId));
        }

        if ($fromDate = $request->input('from_date')) {
            $permQuery->whereDate('changed_at', '>=', $fromDate);
            $roleQuery->whereDate('changed_at', '>=', $fromDate);
            $loginQuery->whereDate('login_time', '>=', $fromDate);
        }

        if ($toDate = $request->input('to_date')) {
            $permQuery->whereDate('changed_at', '<=', $toDate);
            $roleQuery->whereDate('changed_at', '<=', $toDate);
            $loginQuery->whereDate('login_time', '<=', $toDate);
        }

        if ($request->input('export') === 'csv') {
            return $this->exportAuditCsv($tab, $permQuery, $roleQuery, $loginQuery);
        }

        $permissionAudits = $permQuery->paginate(20, ['*'], 'perm_page')->withQueryString();
        $roleAudits = $roleQuery->paginate(20, ['*'], 'role_page')->withQueryString();
        $loginAudits = $loginQuery->paginate(20, ['*'], 'login_page')->withQueryString();

        $users = User::orderBy('name')->get();
        $roles = Role::orderBy('role_name')->get();

        return view('admin.reports.access-audit', compact('tab', 'permissionAudits', 'roleAudits', 'loginAudits', 'users', 'roles'));
    }

    protected function exportAuditCsv(string $tab, $permQuery, $roleQuery, $loginQuery)
    {
        return response()->streamDownload(function () use ($tab, $permQuery, $roleQuery, $loginQuery) {
            $out = fopen('php://output', 'w');
            if ($tab === 'roles') {
                fputcsv($out, ['Timestamp', 'User', 'Action', 'Old Role', 'New Role', 'Changed By', 'Remarks']);
                foreach ($roleQuery->get() as $row) {
                    fputcsv($out, [
                        $row->changed_at?->format('Y-m-d H:i:s'),
                        $row->user?->name ?? '-',
                        $row->action_type,
                        $row->oldRole?->role_name ?? '-',
                        $row->newRole?->role_name ?? '-',
                        $row->changedByUser?->name ?? 'System',
                        $row->remarks ?? '-',
                    ]);
                }
            } elseif ($tab === 'logins') {
                fputcsv($out, ['Login Time', 'Logout Time', 'Identifier', 'User', 'Status', 'IP Address', 'Device Info', 'Failure Reason']);
                foreach ($loginQuery->get() as $row) {
                    fputcsv($out, [
                        $row->login_time?->format('Y-m-d H:i:s'),
                        $row->logout_time?->format('Y-m-d H:i:s') ?? '-',
                        $row->login_identifier,
                        $row->user?->name ?? '-',
                        $row->login_status,
                        $row->ip_address,
                        $row->device_info,
                        $row->failure_reason ?? '-',
                    ]);
                }
            } else {
                fputcsv($out, ['Timestamp', 'Role', 'Menu', 'Action', 'Permission Code', 'Old Allowed', 'New Allowed', 'Changed By', 'Reason']);
                foreach ($permQuery->get() as $row) {
                    fputcsv($out, [
                        $row->changed_at?->format('Y-m-d H:i:s'),
                        $row->role?->role_name ?? '-',
                        $row->menu_code,
                        $row->action_code,
                        $row->permission_code,
                        $row->old_permission ? 'Yes' : 'No',
                        $row->new_permission ? 'Yes' : 'No',
                        $row->changedByUser?->name ?? 'System',
                        $row->change_reason ?? '-',
                    ]);
                }
            }
            fclose($out);
        }, "access_audit_{$tab}_" . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv']);
    }
}
