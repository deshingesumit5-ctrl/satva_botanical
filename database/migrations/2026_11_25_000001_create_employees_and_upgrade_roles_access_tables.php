<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table) {
                $table->id();
                $table->string('employee_code', 30)->unique();
                $table->string('employee_name', 120);
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('plant_id')->nullable()->constrained('plants')->nullOnDelete();
                $table->string('designation', 100)->nullable();
                $table->foreignId('default_role_id')->nullable()->constrained('roles')->nullOnDelete();
                $table->string('mobile', 20)->nullable();
                $table->string('email', 150)->nullable();
                $table->date('joining_date')->nullable();
                $table->string('employment_status', 20)->default('Active')->index(); // Active, Inactive, Resigned
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'employee_id')) {
                    $table->foreignId('employee_id')->nullable()->after('user_id')->constrained('employees')->nullOnDelete();
                }
                if (!Schema::hasColumn('users', 'user_status')) {
                    $table->string('user_status', 25)->default('Active')->after('status');
                }
                if (!Schema::hasColumn('users', 'last_login_at')) {
                    $table->timestamp('last_login_at')->nullable()->after('user_status');
                }
                if (!Schema::hasColumn('users', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable()->after('profile_image');
                }
                if (!Schema::hasColumn('users', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
                }
            });
        }

        if (Schema::hasTable('roles')) {
            Schema::table('roles', function (Blueprint $table) {
                if (!Schema::hasColumn('roles', 'role_category')) {
                    $table->string('role_category', 40)->default('Departmental')->after('description');
                }
                if (!Schema::hasColumn('roles', 'is_system_role')) {
                    $table->boolean('is_system_role')->default(false)->after('role_category');
                }
                if (!Schema::hasColumn('roles', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable()->after('status');
                }
                if (!Schema::hasColumn('roles', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
                }
            });
        }

        if (!Schema::hasTable('user_role_mappings')) {
            Schema::create('user_role_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('role_id')->constrained('roles');
                $table->boolean('is_primary')->default(true);
                $table->dateTime('effective_from')->nullable();
                $table->dateTime('effective_to')->nullable();
                $table->string('assignment_status', 20)->default('Active')->index();
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->dateTime('assigned_at')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'assignment_status']);
            });
        }

        if (!Schema::hasTable('role_permission_audits')) {
            Schema::create('role_permission_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->string('menu_code', 100)->index();
                $table->string('action_code', 50)->index();
                $table->string('permission_code', 150)->index();
                $table->boolean('old_permission')->default(false);
                $table->boolean('new_permission')->default(false);
                $table->unsignedBigInteger('changed_by')->nullable()->index();
                $table->timestamp('changed_at')->useCurrent();
                $table->text('change_reason')->nullable();
            });
        }

        if (!Schema::hasTable('user_role_audits')) {
            Schema::create('user_role_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('old_role_id')->nullable();
                $table->unsignedBigInteger('new_role_id')->nullable();
                $table->string('action_type', 30)->default('Assign'); // Assign, Change, Remove
                $table->unsignedBigInteger('changed_by')->nullable()->index();
                $table->timestamp('changed_at')->useCurrent();
                $table->text('remarks')->nullable();
            });
        }

        if (!Schema::hasTable('user_login_audits')) {
            Schema::create('user_login_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('login_identifier', 150)->nullable();
                $table->timestamp('login_time')->nullable();
                $table->timestamp('logout_time')->nullable();
                $table->string('login_status', 20)->index(); // Success, Failed
                $table->string('ip_address', 45)->nullable();
                $table->text('device_info')->nullable();
                $table->string('failure_reason', 255)->nullable();
            });
        }

        if (!Schema::hasTable('permission_change_requests')) {
            Schema::create('permission_change_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->json('requested_permissions');
                $table->string('status', 20)->default('Pending')->index(); // Pending, Approved, Rejected
                $table->unsignedBigInteger('requested_by');
                $table->timestamp('requested_at')->useCurrent();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('system_settings')) {
            Schema::table('system_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('system_settings', 'allow_multi_role_assignment')) {
                    $table->boolean('allow_multi_role_assignment')->default(false);
                }
                if (!Schema::hasColumn('system_settings', 'enable_role_permission_maker_checker')) {
                    $table->boolean('enable_role_permission_maker_checker')->default(false);
                }
                if (!Schema::hasColumn('system_settings', 'auto_deactivate_user_on_employee_exit')) {
                    $table->boolean('auto_deactivate_user_on_employee_exit')->default(true);
                }
                if (!Schema::hasColumn('system_settings', 'enable_supplier_approval_workflow')) {
                    $table->boolean('enable_supplier_approval_workflow')->default(false);
                }
                if (!Schema::hasColumn('system_settings', 'enable_supplier_maker_checker')) {
                    $table->boolean('enable_supplier_maker_checker')->default(false);
                }
                if (!Schema::hasColumn('system_settings', 'supplier_credit_limit_action')) {
                    $table->string('supplier_credit_limit_action', 20)->default('Warn');
                }
                if (!Schema::hasColumn('system_settings', 'allow_manual_supplier_code')) {
                    $table->boolean('allow_manual_supplier_code')->default(true);
                }
                if (!Schema::hasColumn('system_settings', 'supplier_types')) {
                    $table->json('supplier_types')->nullable();
                }
                if (!Schema::hasColumn('system_settings', 'supplier_business_types')) {
                    $table->json('supplier_business_types')->nullable();
                }
                if (!Schema::hasColumn('system_settings', 'supplier_payment_terms_options')) {
                    $table->json('supplier_payment_terms_options')->nullable();
                }
            });
        }

        // Backfill system role flags
        DB::table('roles')->whereIn('role_code', ['super_admin', 'Super Admin', 'plant_admin', 'master_admin'])->update([
            'role_category' => 'Administrative',
        ]);
        DB::table('roles')->whereIn('role_code', ['super_admin', 'Super Admin'])->update([
            'is_system_role' => true,
        ]);

        // Backfill EMP-0001 for USR-0001 and existing users' user_status & role mappings
        $users = DB::table('users')->whereNull('deleted_at')->get();
        foreach ($users as $u) {
            DB::table('users')->where('id', $u->id)->update([
                'user_status' => $u->status ?? 'Active',
            ]);

            if ($u->role_id && !DB::table('user_role_mappings')->where('user_id', $u->id)->exists()) {
                DB::table('user_role_mappings')->insert([
                    'user_id' => $u->id,
                    'role_id' => $u->role_id,
                    'is_primary' => true,
                    'effective_from' => $u->created_at ?? now(),
                    'assignment_status' => ($u->status === 'Active') ? 'Active' : 'Inactive',
                    'assigned_at' => $u->created_at ?? now(),
                    'remarks' => 'Initial primary role mapping backfill',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($u->user_id === 'USR-0001' && !$u->employee_id) {
                $empId = DB::table('employees')->where('employee_code', 'EMP-0001')->value('id');
                if (!$empId) {
                    $empId = DB::table('employees')->insertGetId([
                        'employee_code' => 'EMP-0001',
                        'employee_name' => $u->name ?: 'Super Admin',
                        'department_id' => $u->department_id,
                        'plant_id' => $u->plant_id,
                        'designation' => 'System Administrator',
                        'default_role_id' => $u->role_id,
                        'mobile' => $u->mobile,
                        'email' => $u->email,
                        'joining_date' => now()->toDateString(),
                        'employment_status' => 'Active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('users')->where('id', $u->id)->update(['employee_id' => $empId]);
            }
        }
    }

    public function down(): void
    {
        // Additive upgrade migration: do not drop existing production tables or data.
    }
};
