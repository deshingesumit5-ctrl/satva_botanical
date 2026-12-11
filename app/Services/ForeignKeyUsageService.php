<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ForeignKeyUsageService
{
    /** @var array<string, array<int, array{table: string, column: string}>> */
    private array $fkCache = [];

    /** @var array<string, bool> */
    private array $deletedAtCache = [];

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
        $usage = $this->getUsageBreakdownsForIds($tableName, [$recordId], $referencedColumn, $ignoreTables)[$recordId] ?? [];

        foreach ($extraChecks as $label => $callback) {
            $count = (int) $callback($recordId);
            if ($count > 0) {
                $usage[$label] = ($usage[$label] ?? 0) + $count;
            }
        }

        return $usage;
    }

    /**
     * Batch foreign-key usage breakdown for many IDs with one grouped query per referencing table.
     *
     * @param  array<int, int|string>  $recordIds
     * @param  array<int, string>  $ignoreTables
     * @return array<int|string, array<string, int>>
     */
    public function getUsageBreakdownsForIds(
        string $tableName,
        array $recordIds,
        string $referencedColumn = 'id',
        array $ignoreTables = []
    ): array {
        $ids = array_values(array_unique(array_filter($recordIds, fn ($v) => $v !== null && $v !== '')));
        if ($ids === []) {
            return [];
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = [];
        }

        $fkColumns = $this->discoverReferencingForeignKeys($tableName, $referencedColumn);

        foreach ($fkColumns as $fk) {
            $refTable = $fk['table'];
            $refCol = $fk['column'];

            if (in_array($refTable, $ignoreTables, true)) {
                continue;
            }

            $query = DB::table($refTable)
                ->select($refCol)
                ->selectRaw('COUNT(*) AS usage_count')
                ->whereIn($refCol, $ids);

            if ($refTable === $tableName) {
                // Exclude direct self-references to the same row ID
                $query->whereColumn('id', '!=', $refCol);
            }

            if ($this->hasDeletedAt($refTable)) {
                $query->whereNull('deleted_at');
            }

            $rows = $query->groupBy($refCol)->get();
            if ($rows->isEmpty()) {
                continue;
            }

            $label = ucwords(str_replace('_', ' ', $refTable)) . " ({$refCol})";
            foreach ($rows as $row) {
                $refVal = $row->{$refCol};
                $cnt = (int) $row->usage_count;
                if ($cnt > 0 && array_key_exists($refVal, $result)) {
                    $result[$refVal][$label] = ($result[$refVal][$label] ?? 0) + $cnt;
                }
            }
        }

        return $result;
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
     * Check whether a table uses soft deletes, memoized per connection/table in this request.
     */
    private function hasDeletedAt(string $tableName): bool
    {
        $key = DB::getDriverName().'|'.(string) DB::getDatabaseName().'|'.$tableName;
        if (!array_key_exists($key, $this->deletedAtCache)) {
            $this->deletedAtCache[$key] = Schema::hasColumn($tableName, 'deleted_at');
        }

        return $this->deletedAtCache[$key];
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
        $dbKey = $driver === 'sqlite' ? 'sqlite' : (string) DB::getDatabaseName();
        $cacheKey = "{$driver}|{$dbKey}|{$tableName}|{$referencedColumn}";

        if (array_key_exists($cacheKey, $this->fkCache)) {
            return $this->fkCache[$cacheKey];
        }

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

            return $this->fkCache[$cacheKey] = array_map(fn($r) => [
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

            return $this->fkCache[$cacheKey] = array_map(fn($r) => [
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

            return $this->fkCache[$cacheKey] = $results;
        }

        return $this->fkCache[$cacheKey] = [];
    }
}
