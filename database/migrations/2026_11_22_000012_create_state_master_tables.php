<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('state_master')) {
            Schema::create('state_master', function (Blueprint $table) {
                $table->id();
                $table->string('state_name', 150);
                $table->string('gst_state_code', 10);
                $table->string('state_type', 30)->default('STATE');
                $table->text('remarks')->nullable();
                $table->string('status', 20)->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['gst_state_code']);
                $table->index(['state_type']);
                $table->index(['status']);
            });
        }

        if (!Schema::hasTable('state_master_audit')) {
            Schema::create('state_master_audit', function (Blueprint $table) {
                $table->id();
                $table->foreignId('state_id')->constrained('state_master')->cascadeOnDelete();
                $table->string('action_type', 20);
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamp('changed_at')->useCurrent();

                $table->index(['state_id', 'changed_at']);
            });
        }
    }

    public function down(): void
    {
        // Additive migration rule: do not drop tables or data on rollback.
    }
};
