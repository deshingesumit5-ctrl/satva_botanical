<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add state_id & gst_registered (and missing address columns on company_settings/customers)
        if (!Schema::hasColumn('company_settings', 'city')) {
            Schema::table('company_settings', function (Blueprint $table) {
                $table->string('city', 100)->nullable()->after('address');
                $table->string('state', 100)->nullable()->after('city');
                $table->string('pincode', 20)->nullable()->after('state');
                $table->foreignId('state_id')->nullable()->after('state')->constrained('state_master')->nullOnDelete();
                $table->boolean('gst_registered')->default(false)->after('gstin');
            });
        } elseif (!Schema::hasColumn('company_settings', 'state_id')) {
            Schema::table('company_settings', function (Blueprint $table) {
                $table->foreignId('state_id')->nullable()->constrained('state_master')->nullOnDelete();
                $table->boolean('gst_registered')->default(false);
            });
        }

        if (!Schema::hasColumn('plants', 'state_id')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->foreignId('state_id')->nullable()->after('address')->constrained('state_master')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('suppliers', 'state_id')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->foreignId('state_id')->nullable()->after('state')->constrained('state_master')->nullOnDelete();
                $table->boolean('gst_registered')->default(false)->after('gstin');
            });
        }

        if (!Schema::hasColumn('customers', 'state_id')) {
            Schema::table('customers', function (Blueprint $table) {
                if (!Schema::hasColumn('customers', 'city')) {
                    $table->string('city', 100)->nullable()->after('shipping_address');
                }
                if (!Schema::hasColumn('customers', 'state')) {
                    $table->string('state', 100)->nullable()->after('city');
                }
                $table->foreignId('state_id')->nullable()->after('state')->constrained('state_master')->nullOnDelete();
                $table->boolean('gst_registered')->default(false)->after('gstin');
            });
        }

        // 2. GST Registration Tables (Company, Supplier, Customer)
        if (!Schema::hasTable('company_gst_registrations')) {
            Schema::create('company_gst_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_setting_id')->constrained('company_settings')->cascadeOnDelete();
                $table->string('gstin', 15);
                $table->foreignId('state_id')->nullable()->constrained('state_master')->nullOnDelete();
                $table->text('registration_address')->nullable();
                $table->date('effective_date')->nullable();
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['company_setting_id', 'status']);
            });
        }

        if (!Schema::hasTable('supplier_gst_registrations')) {
            Schema::create('supplier_gst_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('gstin', 15);
                $table->foreignId('state_id')->nullable()->constrained('state_master')->nullOnDelete();
                $table->text('registration_address')->nullable();
                $table->date('effective_date')->nullable();
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['supplier_id', 'status']);
            });
        }

        if (!Schema::hasTable('customer_gst_registrations')) {
            Schema::create('customer_gst_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('gstin', 15);
                $table->foreignId('state_id')->nullable()->constrained('state_master')->nullOnDelete();
                $table->text('registration_address')->nullable();
                $table->date('effective_date')->nullable();
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['customer_id', 'status']);
            });
        }

        // 3. Tax Snapshot & Registration Reference columns on Commercial Documents
        foreach (['purchase_orders', 'purchase_invoices', 'sales_orders', 'sales_invoices'] as $docTable) {
            if (!Schema::hasColumn($docTable, 'tax_snapshot')) {
                Schema::table($docTable, function (Blueprint $table) {
                    $table->unsignedBigInteger('company_gst_registration_id')->nullable();
                    $table->unsignedBigInteger('party_gst_registration_id')->nullable();
                    $table->foreignId('place_of_supply_state_id')->nullable()->constrained('state_master')->nullOnDelete();
                    $table->string('tax_type', 20)->nullable();
                    $table->json('tax_snapshot')->nullable();
                });
            }
        }

        // 4. Data Migration: Match address state text -> state_id & migrate existing GSTINs
        $states = DB::table('state_master')->get(['id', 'state_name', 'gst_state_code']);
        $byNameLower = [];
        $byCode = [];
        foreach ($states as $s) {
            $byNameLower[mb_strtolower(trim((string) $s->state_name))] = $s->id;
            $byCode[trim((string) $s->gst_state_code)] = $s->id;
        }

        // Company settings address state & GSTIN
        foreach (DB::table('company_settings')->get() as $co) {
            $addrStateId = $co->state_id;
            if (!$addrStateId && !empty($co->state)) {
                $key = mb_strtolower(trim((string) $co->state));
                $addrStateId = $byNameLower[$key] ?? ($byCode[trim((string) $co->state)] ?? null);
            }
            $hasGstin = !empty(trim((string) ($co->gstin ?? '')));
            DB::table('company_settings')->where('id', $co->id)->update([
                'state_id'       => $addrStateId,
                'gst_registered' => $hasGstin ? 1 : ($co->gst_registered ?? 0),
            ]);

            if ($hasGstin && !DB::table('company_gst_registrations')->where('company_setting_id', $co->id)->exists()) {
                $gstin = strtoupper(trim((string) $co->gstin));
                $prefix = substr($gstin, 0, 2);
                DB::table('company_gst_registrations')->insert([
                    'company_setting_id'   => $co->id,
                    'gstin'                => $gstin,
                    'state_id'             => $byCode[$prefix] ?? null,
                    'registration_address' => $co->address ?? null,
                    'status'               => 'Active',
                    'is_default'           => true,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]);
            }
        }

        // Suppliers address state & GSTIN
        foreach (DB::table('suppliers')->get() as $sup) {
            $addrStateId = $sup->state_id;
            if (!$addrStateId && !empty($sup->state)) {
                $key = mb_strtolower(trim((string) $sup->state));
                $addrStateId = $byNameLower[$key] ?? ($byCode[trim((string) $sup->state)] ?? null);
            }
            $hasGstin = !empty(trim((string) ($sup->gstin ?? '')));
            DB::table('suppliers')->where('id', $sup->id)->update([
                'state_id'       => $addrStateId,
                'gst_registered' => $hasGstin ? 1 : ($sup->gst_registered ?? 0),
            ]);

            if ($hasGstin && !DB::table('supplier_gst_registrations')->where('supplier_id', $sup->id)->exists()) {
                $gstin = strtoupper(trim((string) $sup->gstin));
                $prefix = substr($gstin, 0, 2);
                DB::table('supplier_gst_registrations')->insert([
                    'supplier_id'          => $sup->id,
                    'gstin'                => $gstin,
                    'state_id'             => $byCode[$prefix] ?? null,
                    'registration_address' => $sup->address ?? null,
                    'status'               => 'Active',
                    'is_default'           => true,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]);
            }
        }

        // Customers address state & GSTIN
        foreach (DB::table('customers')->get() as $cust) {
            $addrStateId = $cust->state_id;
            if (!$addrStateId && !empty($cust->state)) {
                $key = mb_strtolower(trim((string) $cust->state));
                $addrStateId = $byNameLower[$key] ?? ($byCode[trim((string) $cust->state)] ?? null);
            }
            $hasGstin = !empty(trim((string) ($cust->gstin ?? '')));
            DB::table('customers')->where('id', $cust->id)->update([
                'state_id'       => $addrStateId,
                'gst_registered' => $hasGstin ? 1 : ($cust->gst_registered ?? 0),
            ]);

            if ($hasGstin && !DB::table('customer_gst_registrations')->where('customer_id', $cust->id)->exists()) {
                $gstin = strtoupper(trim((string) $cust->gstin));
                $prefix = substr($gstin, 0, 2);
                DB::table('customer_gst_registrations')->insert([
                    'customer_id'          => $cust->id,
                    'gstin'                => $gstin,
                    'state_id'             => $byCode[$prefix] ?? null,
                    'registration_address' => $cust->billing_address ?? null,
                    'status'               => 'Active',
                    'is_default'           => true,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Additive migration rule: do not drop tables, columns or data.
    }
};
