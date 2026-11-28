<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Sync PostgreSQL serial/identity sequences after explicit-id inserts or data imports.
        $tables = DB::select(
            "SELECT table_name
             FROM information_schema.columns
             WHERE table_schema = current_schema()
               AND column_name = 'id'
               AND column_default LIKE 'nextval(%'"
        );

        foreach ($tables as $row) {
            $table = $row->table_name;
            $seqRow = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS seq', [$table, 'id']);
            if (!$seqRow || empty($seqRow->seq)) {
                continue;
            }

            $quotedTable = '"' . str_replace('"', '""', $table) . '"';
            $maxId = DB::selectOne("SELECT MAX(id) AS max_id FROM {$quotedTable}");
            $val = (int) ($maxId->max_id ?? 0);

            if ($val > 0) {
                DB::select('SELECT setval(?, ?, true)', [$seqRow->seq, $val]);
            } else {
                DB::select('SELECT setval(?, 1, false)', [$seqRow->seq]);
            }
        }
    }

    public function down(): void
    {
        // Sequence synchronization is non-destructive and does not require rollback.
    }
};
