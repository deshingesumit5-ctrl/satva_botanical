<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('storage_location_audits')) {
            Schema::create('storage_location_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('storage_location_id')->constrained('storage_locations')->cascadeOnDelete();
                $table->string('action_type', 40);
                $table->text('previous_value')->nullable();
                $table->text('updated_value')->nullable();
                $table->text('reason')->nullable();
                $table->unsignedBigInteger('modified_by')->nullable();
                $table->timestamp('modified_at')->useCurrent();

                $table->index(['storage_location_id', 'modified_at'], 'sl_audit_loc_time_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_location_audits');
    }
};
