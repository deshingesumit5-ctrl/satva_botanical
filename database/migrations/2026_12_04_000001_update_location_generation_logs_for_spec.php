<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('location_generation_logs')) {
            return;
        }

        Schema::table('location_generation_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('location_generation_logs', 'existing_count')) {
                $table->unsignedBigInteger('existing_count')->default(0)->after('expected_count');
            }
            if (!Schema::hasColumn('location_generation_logs', 'new_count')) {
                $table->unsignedBigInteger('new_count')->default(0)->after('existing_count');
            }
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE location_generation_logs MODIFY COLUMN generation_scope ENUM('Full Configuration', 'Selected Parent Location', 'Selected Parent') NOT NULL DEFAULT 'Full Configuration'");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE location_generation_logs DROP CONSTRAINT IF EXISTS location_generation_logs_generation_scope_check');
            DB::statement('ALTER TABLE location_generation_logs ALTER COLUMN generation_scope TYPE VARCHAR(50)');
            DB::statement("ALTER TABLE location_generation_logs ADD CONSTRAINT location_generation_logs_generation_scope_check CHECK (generation_scope IN ('Full Configuration', 'Selected Parent Location', 'Selected Parent'))");
        }

        DB::table('location_generation_logs')
            ->where('generation_scope', 'Selected Parent')
            ->update(['generation_scope' => 'Selected Parent Location']);

        // Backfill new_count / existing_count for previously created logs where applicable
        DB::table('location_generation_logs')
            ->select(['id', 'expected_count', 'existing_count', 'new_count', 'generation_type', 'level_progress_json'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $levels = json_decode((string) ($row->level_progress_json ?? '[]'), true);
                    $sumExisting = is_array($levels) ? (int) collect($levels)->sum('existing') : 0;
                    $newCount = $row->generation_type === 'Incremental'
                        ? (int) $row->expected_count
                        : max(0, (int) $row->expected_count - $sumExisting);

                    DB::table('location_generation_logs')
                        ->where('id', $row->id)
                        ->update([
                            'existing_count' => $sumExisting,
                            'new_count'      => $newCount,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (!Schema::hasTable('location_generation_logs')) {
            return;
        }

        DB::table('location_generation_logs')
            ->where('generation_scope', 'Selected Parent Location')
            ->update(['generation_scope' => 'Selected Parent']);

        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE location_generation_logs MODIFY COLUMN generation_scope ENUM('Full Configuration', 'Selected Parent') NOT NULL DEFAULT 'Full Configuration'");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE location_generation_logs DROP CONSTRAINT IF EXISTS location_generation_logs_generation_scope_check');
            DB::statement("ALTER TABLE location_generation_logs ADD CONSTRAINT location_generation_logs_generation_scope_check CHECK (generation_scope IN ('Full Configuration', 'Selected Parent'))");
        }

        Schema::table('location_generation_logs', function (Blueprint $table) {
            if (Schema::hasColumn('location_generation_logs', 'new_count')) {
                $table->dropColumn('new_count');
            }
            if (Schema::hasColumn('location_generation_logs', 'existing_count')) {
                $table->dropColumn('existing_count');
            }
        });
    }
};
