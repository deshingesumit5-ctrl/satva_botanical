<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('supplier_gst_registrations')) {
            return;
        }

        Schema::table('supplier_gst_registrations', function (Blueprint $table) {
            if (!Schema::hasColumn('supplier_gst_registrations', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('verification_status');
            }
            if (!Schema::hasColumn('supplier_gst_registrations', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('supplier_gst_registrations')) {
            return;
        }

        Schema::table('supplier_gst_registrations', function (Blueprint $table) {
            $drops = [];
            if (Schema::hasColumn('supplier_gst_registrations', 'verified_at')) {
                $drops[] = 'verified_at';
            }
            if (Schema::hasColumn('supplier_gst_registrations', 'verified_by')) {
                $drops[] = 'verified_by';
            }
            if (!empty($drops)) {
                $table->dropColumn($drops);
            }
        });
    }
};
