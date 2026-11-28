<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionService;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        PermissionService::ensurePermissionsExist();

        $permissions = Permission::all();
        $roles = Role::all()->keyBy('role_code');
        $now = now();
        $rows = [];

        $addRolePerms = function ($roleCode, $permIds) use ($roles, $now, &$rows) {
            if (!isset($roles[$roleCode])) {
                return;
            }
            $roleId = $roles[$roleCode]->id;
            foreach ($permIds as $pid) {
                $rows["{$roleId}_{$pid}"] = [
                    'role_id' => $roleId,
                    'permission_id' => $pid,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        };

        // Super Admin gets all permissions
        $addRolePerms('super_admin', $permissions->pluck('id'));

        // Plant Admin gets all operational permissions including Authorize Stage
        $addRolePerms('plant_admin', $permissions->filter(function ($p) {
            return in_array($p->module, ['masters', 'recipe', 'purchase', 'inventory', 'production', 'qc', 'commercial', 'costing', 'reports']);
        })->pluck('id'));

        // Production Supervisor gets production (including Authorize Stage), inventory, qc view
        $addRolePerms('production_supervisor', $permissions->filter(function ($p) {
            return in_array($p->module, ['production', 'masters']) ||
                ($p->module === 'inventory' && in_array($p->action, ['view', 'add'])) ||
                ($p->module === 'qc' && $p->action === 'view') ||
                ($p->module === 'recipe' && $p->action === 'view');
        })->pluck('id'));

        // Store Manager gets inventory, purchase grn, masters view
        $addRolePerms('store_manager', $permissions->filter(function ($p) {
            return $p->module === 'inventory' ||
                ($p->module === 'purchase' && in_array($p->screen, ['grn', 'requisitions'])) ||
                ($p->module === 'masters' && $p->action === 'view');
        })->pluck('id'));

        // QC Manager gets qc module, masters view
        $addRolePerms('qc_manager', $permissions->filter(function ($p) {
            return $p->module === 'qc' ||
                ($p->module === 'production' && in_array($p->action, ['view', 'rework'])) ||
                ($p->module === 'masters' && $p->screen === 'qc_tests');
        })->pluck('id'));

        // Recipe Admin gets recipe and process masters
        $addRolePerms('recipe_admin', $permissions->filter(function ($p) {
            return $p->module === 'recipe' ||
                ($p->module === 'masters' && in_array($p->screen, ['stages', 'activities', 'parameters', 'equipments', 'qc_tests', 'products', 'materials']));
        })->pluck('id'));

        if (!empty($rows)) {
            \Illuminate\Support\Facades\DB::table('role_permissions')->upsert(
                array_values($rows),
                ['role_id', 'permission_id'],
                ['updated_at']
            );
        }
    }
}
