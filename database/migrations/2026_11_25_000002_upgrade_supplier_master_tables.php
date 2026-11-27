<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                if (!Schema::hasColumn('suppliers', 'display_name')) {
                    $table->string('display_name', 150)->nullable()->after('name');
                }
                if (!Schema::hasColumn('suppliers', 'supplier_type')) {
                    $table->string('supplier_type', 60)->nullable()->after('display_name');
                }
                if (!Schema::hasColumn('suppliers', 'business_type')) {
                    $table->string('business_type', 80)->nullable()->after('supplier_type');
                }
                if (!Schema::hasColumn('suppliers', 'designation')) {
                    $table->string('designation', 100)->nullable()->after('contact_person');
                }
                if (!Schema::hasColumn('suppliers', 'alternate_mobile')) {
                    $table->string('alternate_mobile', 20)->nullable()->after('mobile');
                }
                if (!Schema::hasColumn('suppliers', 'alternate_email')) {
                    $table->string('alternate_email', 120)->nullable()->after('email');
                }
                if (!Schema::hasColumn('suppliers', 'website')) {
                    $table->string('website', 255)->nullable()->after('alternate_email');
                }
                if (!Schema::hasColumn('suppliers', 'supplier_status')) {
                    $table->string('supplier_status', 30)->default('Active')->after('status')->index();
                }
                if (!Schema::hasColumn('suppliers', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable()->after('supplier_status');
                }
                if (!Schema::hasColumn('suppliers', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
                }
            });
        }

        if (!Schema::hasTable('supplier_addresses')) {
            Schema::create('supplier_addresses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('address_type', 30)->default('Registered'); // Registered, Communication, Additional
                $table->boolean('same_as_registered')->default(false);
                $table->text('address_line_1');
                $table->string('address_line_2', 255)->nullable();
                $table->string('landmark', 255)->nullable();
                $table->string('locality', 150)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('district', 100)->nullable();
                $table->foreignId('state_id')->nullable()->constrained('state_master')->nullOnDelete();
                $table->string('state_code', 10)->nullable();
                $table->string('pincode', 20)->nullable();
                $table->string('country', 80)->default('India');
                $table->text('remarks')->nullable();
                $table->boolean('is_default')->default(false);
                $table->string('status', 20)->default('Active');
                $table->timestamps();

                $table->index(['supplier_id', 'address_type']);
            });
        }

        if (Schema::hasTable('supplier_gst_registrations')) {
            Schema::table('supplier_gst_registrations', function (Blueprint $table) {
                if (!Schema::hasColumn('supplier_gst_registrations', 'registration_type')) {
                    $table->string('registration_type', 40)->default('Regular')->after('gstin');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'gst_state_code')) {
                    $table->string('gst_state_code', 10)->nullable()->after('state_id');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'gst_pincode')) {
                    $table->string('gst_pincode', 20)->nullable()->after('registration_address');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'effective_from')) {
                    $table->date('effective_from')->nullable()->after('effective_date');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'effective_to')) {
                    $table->date('effective_to')->nullable()->after('effective_from');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'certificate_path')) {
                    $table->string('certificate_path', 255)->nullable()->after('is_default');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'verification_status')) {
                    $table->string('verification_status', 30)->default('Pending')->after('certificate_path');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'remarks')) {
                    $table->text('remarks')->nullable()->after('verification_status');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'gst_status')) {
                    $table->string('gst_status', 30)->default('Active')->after('status');
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable();
                }
                if (!Schema::hasColumn('supplier_gst_registrations', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable();
                }
            });
        }

        if (!Schema::hasTable('supplier_bank_details')) {
            Schema::create('supplier_bank_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('account_holder_name', 150);
                $table->string('bank_name', 120);
                $table->string('branch_name', 120)->nullable();
                $table->string('branch_city', 100)->nullable();
                $table->text('account_number_encrypted');
                $table->string('account_number_last4', 8)->nullable();
                $table->string('ifsc_code', 20);
                $table->string('micr_code', 20)->nullable();
                $table->string('account_type', 50)->nullable();
                $table->text('bank_address')->nullable();
                $table->boolean('is_default')->default(false);
                $table->string('proof_path', 255)->nullable();
                $table->string('verification_status', 30)->default('Pending');
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->string('status', 20)->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['supplier_id', 'status']);
            });
        }

        if (!Schema::hasTable('supplier_commercial_terms')) {
            Schema::create('supplier_commercial_terms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('payment_terms', 100)->default('30 Days Credit');
                $table->unsignedInteger('credit_period_days')->default(0);
                $table->decimal('credit_limit', 14, 2)->nullable();
                $table->boolean('advance_payment_applicable')->default(false);
                $table->decimal('advance_percentage', 5, 2)->nullable();
                $table->string('payment_method', 50)->nullable();
                $table->string('currency_code', 10)->default('INR');
                $table->string('purchase_contact_person', 120)->nullable();
                $table->text('delivery_terms')->nullable();
                $table->string('freight_responsibility', 40)->nullable();
                $table->unsignedInteger('standard_lead_time_days')->nullable();
                $table->decimal('minimum_order_value', 14, 2)->nullable();
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->text('remarks')->nullable();
                $table->string('status', 20)->default('Active');
                $table->timestamps();

                $table->index(['supplier_id', 'status']);
            });
        }

        if (!Schema::hasTable('supplier_documents')) {
            Schema::create('supplier_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('document_type', 80);
                $table->string('document_number', 100)->nullable();
                $table->string('document_name', 255);
                $table->string('file_reference', 255);
                $table->unsignedInteger('version')->default(1);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamp('uploaded_at')->nullable();
                $table->date('expiry_date')->nullable();
                $table->string('verification_status', 30)->default('Pending');
                $table->text('remarks')->nullable();
                $table->string('status', 20)->default('Active');
                $table->timestamps();

                $table->index(['supplier_id', 'document_type']);
            });
        }

        if (!Schema::hasTable('supplier_approval_histories')) {
            Schema::create('supplier_approval_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->string('action', 30); // Submitted, Approved, Rejected, Blocked, Activated, Deactivated
                $table->unsignedBigInteger('action_by')->nullable();
                $table->timestamp('action_at')->useCurrent();
                $table->text('remarks')->nullable();
            });
        }

        // Backfill existing suppliers & GST registrations
        $stateCodes = DB::table('state_master')->pluck('gst_state_code', 'id');

        foreach (DB::table('supplier_gst_registrations')->get() as $reg) {
            DB::table('supplier_gst_registrations')->where('id', $reg->id)->update([
                'effective_from' => $reg->effective_from ?? $reg->effective_date,
                'gst_state_code' => $reg->gst_state_code ?? ($reg->state_id ? ($stateCodes[$reg->state_id] ?? null) : null),
                'gst_status' => $reg->gst_status ?? ($reg->status ?? 'Active'),
            ]);
        }

        foreach (DB::table('suppliers')->get() as $sup) {
            DB::table('suppliers')->where('id', $sup->id)->update([
                'supplier_status' => $sup->supplier_status ?: ($sup->status ?? 'Active'),
            ]);

            if (!DB::table('supplier_addresses')->where('supplier_id', $sup->id)->exists() && (!empty($sup->address) || !empty($sup->state_id))) {
                DB::table('supplier_addresses')->insert([
                    'supplier_id' => $sup->id,
                    'address_type' => 'Registered',
                    'same_as_registered' => false,
                    'address_line_1' => $sup->address ?: '-',
                    'landmark' => $sup->landmark,
                    'city' => $sup->city,
                    'state_id' => $sup->state_id,
                    'state_code' => $sup->state_id ? ($stateCodes[$sup->state_id] ?? null) : null,
                    'pincode' => $sup->pincode,
                    'country' => 'India',
                    'is_default' => true,
                    'status' => 'Active',
                    'created_at' => $sup->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            }

            if (!DB::table('supplier_bank_details')->where('supplier_id', $sup->id)->exists() && (!empty($sup->bank_name) || !empty($sup->account_no))) {
                $acctNo = trim((string) ($sup->account_no ?? ''));
                DB::table('supplier_bank_details')->insert([
                    'supplier_id' => $sup->id,
                    'account_holder_name' => $sup->name,
                    'bank_name' => $sup->bank_name ?: 'Bank',
                    'branch_name' => $sup->branch_name,
                    'branch_city' => $sup->branch_city,
                    'account_number_encrypted' => $acctNo !== '' ? Crypt::encryptString($acctNo) : Crypt::encryptString(''),
                    'account_number_last4' => $acctNo !== '' ? substr($acctNo, -4) : null,
                    'ifsc_code' => $sup->ifsc_code ?: '',
                    'micr_code' => $sup->micr_code,
                    'account_type' => $sup->account_type ?: 'Current',
                    'is_default' => true,
                    'verification_status' => 'Pending',
                    'status' => 'Active',
                    'created_at' => $sup->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            }

            if (!DB::table('supplier_commercial_terms')->where('supplier_id', $sup->id)->exists()) {
                $pt = trim((string) ($sup->payment_terms ?? ''));
                preg_match('/(\d+)/', $pt, $m);
                $days = isset($m[1]) ? (int) $m[1] : 30;
                DB::table('supplier_commercial_terms')->insert([
                    'supplier_id' => $sup->id,
                    'payment_terms' => $pt !== '' ? $pt : '30 Days Credit',
                    'credit_period_days' => $days,
                    'currency_code' => 'INR',
                    'status' => 'Active',
                    'created_at' => $sup->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Additive upgrade migration: do not drop existing tables or data.
    }
};
