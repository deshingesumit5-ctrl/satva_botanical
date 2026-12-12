<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                if (!Schema::hasColumn('customers', 'opening_balance')) {
                    $table->decimal('opening_balance', 12, 2)->default(0)->after('credit_limit');
                }
                if (!Schema::hasColumn('customers', 'state_code')) {
                    $table->string('state_code', 10)->nullable()->after('state_id');
                }
            });

            if (Schema::hasTable('state_master') && Schema::hasColumn('customers', 'state_id') && Schema::hasColumn('customers', 'state_code')) {
                $codes = DB::table('state_master')->pluck('gst_state_code', 'id');
                foreach (DB::table('customers')->whereNotNull('state_id')->get(['id', 'state_id', 'state_code']) as $cust) {
                    if (empty($cust->state_code) && isset($codes[$cust->state_id])) {
                        DB::table('customers')->where('id', $cust->id)->update([
                            'state_code' => $codes[$cust->state_id],
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers')) {
            $drop = array_values(array_filter(
                ['opening_balance', 'state_code'],
                fn ($col) => Schema::hasColumn('customers', $col)
            ));
            if ($drop !== []) {
                Schema::table('customers', function (Blueprint $table) use ($drop) {
                    $table->dropColumn($drop);
                });
            }
        }
    }
};
