<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ForeignKeyUsageService
{
    /**
     * Inspect the database schema dynamically for all foreign keys referencing
     * the given table/column, plus optional extra non-FK usage checks.
     *
     * @param  string  $tableName
     * @param  int|string  $recordId
     * @param  string  $referencedColumn
     * @param  array<string, callable>  $extraChecks  Map of label => fn($recordId): int
     * @param  array<string>  $ignoreTables
     * @return array<string, int>  Map of human-readable reference source => count (> 0 only)
     */
    public function getUsageBreakdown(
        string $tableName,
        int|string $recordId,
        string $referencedColumn = 'id',
        array $extraChecks = [],
        array $ignoreTables = []
    ): array {
        $usage = [];
        $fkColumns = $this->discoverReferencingForeignKeys($tableName, $referencedColumn);

        foreach ($fkColumns as $fk) {
            $refTable = $fk['table'];
            $refCol = $fk['column'];

            if (in_array($refTable, $ignoreTables, true)) {
                continue;
            }

            // Exclude direct self-references to the same row ID
            if ($refTable === $tableName) {
                $query = DB::table($refTable)->where($refCol, $recordId)->where('id', '!=', $recordId);
            } else {
                $query = DB::table($refTable)->where($refCol, $recordId);
            }

            if (Schema::hasColumn($refTable, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $count = $query->count();
            if ($count > 0) {
                $label = ucwords(str_replace('_', ' ', $refTable)) . " ({$refCol})";
                $usage[$label] = ($usage[$label] ?? 0) + $count;
            }
        }

        foreach ($extraChecks as $label => $callback) {
            $count = (int) $callback($recordId);
            if ($count > 0) {
                $usage[$label] = ($usage[$label] ?? 0) + $count;
            }
        }

        return $usage;
    }

    /**
     * Determine whether any table references this record.
     */
    public function isInUse(
        string $tableName,
        int|string $recordId,
        string $referencedColumn = 'id',
        array $extraChecks = [],
        array $ignoreTables = []
    ): bool {
        return !empty($this->getUsageBreakdown($tableName, $recordId, $referencedColumn, $extraChecks, $ignoreTables));
    }

    /**
     * Total number of referencing rows across all discovered tables/checks.
     */
    public function countUsages(
        string $tableName,
        int|string $recordId,
        string $referencedColumn = 'id',
        array $extraChecks = [],
        array $ignoreTables = []
    ): int {
        return array_sum($this->getUsageBreakdown($tableName, $recordId, $referencedColumn, $extraChecks, $ignoreTables));
    }

    /**
     * Discover all foreign key constraints in the current database schema
     * that point to $tableName.$referencedColumn.
     *
     * @return array<int, array{table: string, column: string}>
     */
    public function discoverReferencingForeignKeys(string $tableName, string $referencedColumn = 'id'): array
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $dbName = DB::getDatabaseName();
            $rows = DB::select(
                'SELECT TABLE_NAME AS ref_table, COLUMN_NAME AS ref_column
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE REFERENCED_TABLE_SCHEMA = ?
                   AND REFERENCED_TABLE_NAME = ?
                   AND REFERENCED_COLUMN_NAME = ?',
                [$dbName, $tableName, $referencedColumn]
            );

            return array_map(fn($r) => [
                'table'  => $r->ref_table,
                'column' => $r->ref_column,
            ], $rows);
        }

        if ($driver === 'pgsql') {
            $rows = DB::select(
                "SELECT kcu.table_name AS ref_table, kcu.column_name AS ref_column
                 FROM information_schema.table_constraints AS tc
                 JOIN information_schema.key_column_usage AS kcu
                   ON tc.constraint_name = kcu.constraint_name
                   AND tc.table_schema = kcu.table_schema
                 JOIN information_schema.constraint_column_usage AS ccu
                   ON ccu.constraint_name = tc.constraint_name
                   AND ccu.table_schema = tc.table_schema
                 WHERE tc.constraint_type = 'FOREIGN KEY'
                   AND tc.table_schema = current_schema()
                   AND ccu.table_name = ?
                   AND ccu.column_name = ?",
                [$tableName, $referencedColumn]
            );

            return array_map(fn($r) => [
                'table'  => $r->ref_table,
                'column' => $r->ref_column,
            ], $rows);
        }

        if ($driver === 'sqlite') {
            $results = [];
            $tables = DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
            foreach ($tables as $t) {
                $fks = DB::select("PRAGMA foreign_key_list(\"{$t->name}\")");
                foreach ($fks as $fk) {
                    if ($fk->table === $tableName && $fk->to === $referencedColumn) {
                        $results[] = [
                            'table'  => $t->name,
                            'column' => $fk->from,
                        ];
                    }
                }
            }

            return $results;
        }

        return [];
    }
}
