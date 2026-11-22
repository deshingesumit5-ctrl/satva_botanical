<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('company_settings', 'company_code')) {
                $table->string('company_code', 30)->nullable()->unique()->after('id');
            }
            if (!Schema::hasColumn('company_settings', 'short_name')) {
                $table->string('short_name', 60)->nullable()->after('company_name');
            }
            if (!Schema::hasColumn('company_settings', 'cin_no')) {
                $table->string('cin_no', 40)->nullable()->after('pan');
            }
            if (!Schema::hasColumn('company_settings', 'drug_license_no')) {
                $table->string('drug_license_no', 100)->nullable()->after('cin_no');
            }
            if (!Schema::hasColumn('company_settings', 'communication_address')) {
                $table->text('communication_address')->nullable()->after('address');
            }
            if (!Schema::hasColumn('company_settings', 'contact_person')) {
                $table->string('contact_person', 100)->nullable()->after('pincode');
            }
            if (!Schema::hasColumn('company_settings', 'country')) {
                $table->string('country', 100)->nullable()->default('India')->after('state_id');
            }
        });

        // Backfill company_code on existing company records
        $companies = DB::table('company_settings')->orderBy('id')->get();
        foreach ($companies as $idx => $comp) {
            $updates = [];
            if (!$comp->company_code) {
                $updates['company_code'] = 'COMP-' . str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
            }
            if (!$comp->country) {
                $updates['country'] = 'India';
            }
            if (!empty($updates)) {
                DB::table('company_settings')->where('id', $comp->id)->update($updates);
            }
        }

        Schema::table('plants', function (Blueprint $table) {
            if (!Schema::hasColumn('plants', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('company_settings')->nullOnDelete();
            }
        });

        Schema::table('warehouses', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouses', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('company_settings')->nullOnDelete();
            }
        });

        $defaultCompId = DB::table('company_settings')->orderBy('id')->value('id');
        if ($defaultCompId) {
            DB::table('plants')->whereNull('company_id')->update(['company_id' => $defaultCompId]);
            DB::table('warehouses')->whereNull('company_id')->update(['company_id' => $defaultCompId]);
        }
    }

    public function down(): void
    {
        // Additive upgrade migration
    }
};
