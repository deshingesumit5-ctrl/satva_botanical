<?php

namespace App\Services;

use App\Models\LocationType;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseConfigurationHistory;
use App\Models\WarehouseLocationStructure;
use App\Models\WarehouseLocationStructureDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationStructureService
{
    public const LARGE_SCALE_WARNING_THRESHOLD = 10000;

    /**
     * Validate and calculate dynamic level expectations for structure rows.
     *
     * Inactive level rows (status === 'Inactive') are excluded from expected_location_count,
     * total_levels, and parent/code validation, while still returned in `persist_rows` so
     * Draft / ungenerated structures preserve them instead of discarding or overwriting them.
     *
     * @return array{rows: array<int, array>, persist_rows: array<int, array>, total_levels: int, expected_location_count: int}
     */
    public function validateAndCalculate(Warehouse $warehouse, array $rawLevels, ?User $user = null): array
    {
        if ($warehouse->status !== 'Active') {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Only Active Warehouses can be configured for storage locations.'],
            ]);
        }

        if (!$warehouse->supportsDetailedLocationTracking()) {
            throw ValidationException::withMessages([
                'warehouse_id' => ["Warehouse '{$warehouse->name}' has Detailed Location Tracking disabled. Enable it in Warehouse Master first."],
            ]);
        }

        $actor = $user ?: auth()->user();
        $canOverrideStorage = $actor ? $actor->hasPermission('masters.location_structures.override') : false;

        $orderedInputs = collect($rawLevels)
            ->map(function ($r, $k) {
                if (!is_array($r)) {
                    return null;
                }
                $r['_input_key'] = $k;
                return $r;
            })
            ->filter(fn ($r) => $r !== null && !empty($r['location_type_id']))
            ->sortBy(fn ($r) => (int) ($r['hierarchy_sequence'] ?? 0))
            ->values();

        $activeCount = $orderedInputs->filter(fn ($r) => ($r['status'] ?? 'Active') !== 'Inactive')->count();
        if ($activeCount === 0) {
            throw ValidationException::withMessages([
                'levels' => ['At least one active storage hierarchy level must be configured.'],
            ]);
        }

        $allTypeIds = $orderedInputs->pluck('location_type_id')
            ->merge($orderedInputs->pluck('parent_location_type_id'))
            ->filter(fn ($v) => $v !== '' && $v !== null)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
        $locationTypes = LocationType::whereIn('id', $allTypeIds)->get()->keyBy('id');

        $seenTypes = [];
        $countByTypeId = [];
        $prefixScopeMap = [];
        $processed = [];
        $persistRows = [];
        $seqCounter = 1;

        foreach ($orderedInputs as $idx => $row) {
            $errIdx = $row['_input_key'] ?? $idx;
            $typeId = (int) $row['location_type_id'];
            $locType = $locationTypes->get($typeId);
            $rowStatus = ($row['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

            $parentTypeId = isset($row['parent_location_type_id']) && $row['parent_location_type_id'] !== '' && $row['parent_location_type_id'] !== null
                ? (int) $row['parent_location_type_id']
                : null;

            if ($rowStatus === 'Inactive') {
                if (!$locType) {
                    continue;
                }

                $allowStorage = (bool) $locType->allow_inventory_storage;
                if ($locType->allow_inventory_storage || $canOverrideStorage) {
                    if (array_key_exists('allow_inventory_storage', $row)) {
                        $allowStorage = filter_var($row['allow_inventory_storage'], FILTER_VALIDATE_BOOLEAN);
                    }
                } else {
                    $allowStorage = false;
                }

                $persistRows[] = [
                    'location_type_id'        => $typeId,
                    'parent_location_type_id' => ($parentTypeId && $locationTypes->has($parentTypeId)) ? $parentTypeId : null,
                    'hierarchy_sequence'      => $seqCounter,
                    'number_of_children'      => max(0, (int) ($row['number_of_children'] ?? 0)),
                    'location_code_prefix'    => substr(trim((string) ($row['location_code_prefix'] ?? ($locType->default_numbering_prefix ?? ''))), 0, 20),
                    'numbering_format'        => $row['numbering_format'] ?? ($locType->default_numbering_format ?? 'NUMERIC_PADDED'),
                    'starting_number'         => max(1, (int) ($row['starting_number'] ?? 1)),
                    'number_of_digits'        => max(1, min(6, (int) ($row['number_of_digits'] ?? ($locType->default_digits ?? 2)))),
                    'separator'               => (string) ($row['separator'] ?? ($locType->default_separator ?? '-')),
                    'allow_inventory_storage' => $allowStorage,
                    'expected_count'          => 0,
                    'status'                  => 'Inactive',
                ];
                continue;
            }

            if (!$locType || $locType->status !== 'Active') {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.location_type_id" => ['All selected Location Types must exist and be Active.'],
                ]);
            }

            if (in_array($typeId, $seenTypes, true)) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.location_type_id" => ["Duplicate Location Type '{$locType->name}' in the same hierarchy branch is not allowed."],
                ]);
            }

            if ($seqCounter === 1 && $parentTypeId !== null) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.parent_location_type_id" => ['The first hierarchy level must have Warehouse (Root) as its parent.'],
                ]);
            }

            if ($parentTypeId !== null) {
                if ($parentTypeId === $typeId) {
                    throw ValidationException::withMessages([
                        "levels.{$errIdx}.parent_location_type_id" => ['A level cannot be its own parent.'],
                    ]);
                }

                if (!in_array($parentTypeId, $seenTypes, true)) {
                    throw ValidationException::withMessages([
                        "levels.{$errIdx}.parent_location_type_id" => ["Parent Location Type for '{$locType->name}' must appear as an earlier active level in this structure."],
                    ]);
                }

                $parentType = $locationTypes->get($parentTypeId);
                if (!$parentType || !$parentType->can_have_children) {
                    throw ValidationException::withMessages([
                        "levels.{$errIdx}.parent_location_type_id" => ["Location Type '{$parentType?->name}' has Can Have Child Locations = No and cannot act as a parent."],
                    ]);
                }
            }

            $childrenCount = isset($row['number_of_children']) ? (int) $row['number_of_children'] : 0;
            if ($childrenCount < 1) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.number_of_children" => ["Number of Children for '{$locType->name}' must be a positive whole number (>= 1)."],
                ]);
            }

            if (!$locType->allow_multiple_children && $childrenCount > 1) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.number_of_children" => ["Location Type '{$locType->name}' does not allow multiple children (max 1 per parent)."],
                ]);
            }

            $startingNo = isset($row['starting_number']) ? (int) $row['starting_number'] : 1;
            $digits = isset($row['number_of_digits']) ? (int) $row['number_of_digits'] : (int) ($locType->default_digits ?? 2);
            if ($startingNo < 1 || $digits < 1 || $digits > 6) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.starting_number" => ['Starting number must be >= 1 and digits between 1 and 6.'],
                ]);
            }

            $prefix = trim((string) ($row['location_code_prefix'] ?? $locType->default_numbering_prefix ?? ''));
            if ($prefix === '') {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.location_code_prefix" => ["Location Code Prefix is required for '{$locType->name}'."],
                ]);
            }

            $scopeKey = ($parentTypeId ?? 0) . ':' . strtoupper($prefix);
            if (isset($prefixScopeMap[$scopeKey])) {
                throw ValidationException::withMessages([
                    "levels.{$errIdx}.location_code_prefix" => ["Duplicate prefix '{$prefix}' under the same parent scope may cause code collisions."],
                ]);
            }
            $prefixScopeMap[$scopeKey] = true;

            $parentTotal = $parentTypeId ? ($countByTypeId[$parentTypeId] ?? 1) : 1;
            $expectedAtLevel = $parentTotal * $childrenCount;

            $countByTypeId[$typeId] = $expectedAtLevel;
            $seenTypes[] = $typeId;

            if (!$locType->allow_inventory_storage) {
                $requestedAllow = array_key_exists('allow_inventory_storage', $row)
                    && filter_var($row['allow_inventory_storage'], FILTER_VALIDATE_BOOLEAN);
                if ($requestedAllow && !$canOverrideStorage) {
                    throw ValidationException::withMessages([
                        "levels.{$errIdx}.allow_inventory_storage" => ["Inventory storage is disallowed for Location Type '{$locType->name}' (requires Override permission)."],
                    ]);
                }
                $allowStorage = $canOverrideStorage ? $requestedAllow : false;
            } else {
                $allowStorage = array_key_exists('allow_inventory_storage', $row)
                    ? filter_var($row['allow_inventory_storage'], FILTER_VALIDATE_BOOLEAN)
                    : (bool) $locType->allow_inventory_storage;
            }

            $builtRow = [
                'location_type_id'        => $typeId,
                'parent_location_type_id' => $parentTypeId,
                'hierarchy_sequence'      => $seqCounter,
                'number_of_children'      => $childrenCount,
                'location_code_prefix'    => $prefix,
                'numbering_format'        => $row['numbering_format'] ?? ($locType->default_numbering_format ?? 'NUMERIC_PADDED'),
                'starting_number'         => $startingNo,
                'number_of_digits'        => $digits,
                'separator'               => $row['separator'] ?? ($locType->default_separator ?? '-'),
                'allow_inventory_storage' => $allowStorage,
                'expected_count'          => $expectedAtLevel,
                'status'                  => 'Active',
            ];

            $processed[] = $builtRow;
            $persistRows[] = $builtRow;

            $seqCounter++;
        }

        // Validate terminal constraint: if any level cannot have children, no subsequent level may point to it
        // (Already enforced above when checking $parentType->can_have_children!)

        return [
            'rows'                    => $processed,
            'persist_rows'            => $persistRows,
            'total_levels'            => count($processed),
            'expected_location_count' => (int) array_sum(array_column($processed, 'expected_count')),
        ];
    }

    public function saveDraft(array $data, ?WarehouseLocationStructure $existing = null, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($data, $existing, $user) {
            if ($existing && !$existing->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => ['Only Draft structures can be edited directly. Create a new version to modify a Confirmed or Active structure.'],
                ]);
            }

            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            $calc = $this->validateAndCalculate($warehouse, $data['levels'] ?? [], $user);

            if ($existing) {
                $structure = $existing;
                $structure->update([
                    'warehouse_id'            => $warehouse->id,
                    'configuration_name'      => trim((string) $data['configuration_name']),
                    'effective_from'          => $data['effective_from'] ?? null,
                    'total_levels'            => $calc['total_levels'],
                    'expected_location_count' => $calc['expected_location_count'],
                    'remarks'                 => $data['remarks'] ?? null,
                    'updated_by'              => $user?->id,
                ]);
                $structure->details()->delete();
            } else {
                $nextVer = (int) WarehouseLocationStructure::where('warehouse_id', $warehouse->id)->max('version_number') + 1;
                $cfgCode = 'LSC-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $warehouse->code)) . '-V' . $nextVer;
                if (WarehouseLocationStructure::where('configuration_code', $cfgCode)->exists()) {
                    $cfgCode .= '-' . substr((string) uniqid(), -4);
                }

                $structure = WarehouseLocationStructure::create([
                    'warehouse_id'            => $warehouse->id,
                    'configuration_code'      => $cfgCode,
                    'configuration_name'      => trim((string) $data['configuration_name']),
                    'version_number'          => $nextVer,
                    'effective_from'          => $data['effective_from'] ?? null,
                    'status'                  => WarehouseLocationStructure::STATUS_DRAFT,
                    'total_levels'            => $calc['total_levels'],
                    'expected_location_count' => $calc['expected_location_count'],
                    'remarks'                 => $data['remarks'] ?? null,
                    'created_by'              => $user?->id,
                    'updated_by'              => $user?->id,
                ]);
            }

            foreach ($calc['persist_rows'] as $row) {
                $structure->details()->create($row);
            }

            $this->syncWarehouseConfigStatus($warehouse);

            AuditService::log('masters', $structure->configuration_code, $existing ? 'update' : 'create', null, $structure->fresh()->toArray(), 'Saved Location Structure Draft');

            return $structure->fresh(['warehouse', 'details.locationType', 'details.parentLocationType']);
        });
    }

    /**
     * Update an existing non-draft structure safely (full levels when no locations/logs exist, metadata only when locked).
     */
    public function updateConfiguredStructure(array $data, WarehouseLocationStructure $existing, bool $levelsLocked, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($data, $existing, $levelsLocked, $user) {
            $old = $existing->toArray();

            if ($levelsLocked) {
                $existing->update([
                    'configuration_name' => trim((string) $data['configuration_name']),
                    'effective_from'     => $data['effective_from'] ?? null,
                    'remarks'            => $data['remarks'] ?? null,
                    'updated_by'         => $user?->id,
                ]);
                AuditService::log('masters', $existing->configuration_code, 'update', $old, $existing->fresh()->toArray(), 'Updated Location Structure Metadata');

                return $existing->fresh(['warehouse', 'details.locationType', 'details.parentLocationType']);
            }

            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            $calc = $this->validateAndCalculate($warehouse, $data['levels'] ?? [], $user);

            $existing->update([
                'warehouse_id'            => $warehouse->id,
                'configuration_name'      => trim((string) $data['configuration_name']),
                'effective_from'          => $data['effective_from'] ?? null,
                'total_levels'            => $calc['total_levels'],
                'expected_location_count' => $calc['expected_location_count'],
                'remarks'                 => $data['remarks'] ?? null,
                'updated_by'              => $user?->id,
            ]);
            $existing->details()->delete();

            foreach ($calc['persist_rows'] as $row) {
                $existing->details()->create($row);
            }

            $this->syncWarehouseConfigStatus($warehouse);
            AuditService::log('masters', $existing->configuration_code, 'update', $old, $existing->fresh()->toArray(), 'Updated Location Structure');

            return $existing->fresh(['warehouse', 'details.locationType', 'details.parentLocationType']);
        });
    }

    public function confirm(WarehouseLocationStructure $structure, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($structure, $user) {
            if (!in_array($structure->status, [WarehouseLocationStructure::STATUS_DRAFT, WarehouseLocationStructure::STATUS_CONFIRMED], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only Draft structures can be confirmed.'],
                ]);
            }

            $structure->load(['warehouse', 'activeDetails']);
            $rawLevels = $structure->activeDetails->map(fn ($d) => $d->toArray())->all();
            $calc = $this->validateAndCalculate($structure->warehouse, $rawLevels, $user);

            $structure->update([
                'status'                  => WarehouseLocationStructure::STATUS_CONFIRMED,
                'total_levels'            => $calc['total_levels'],
                'expected_location_count' => $calc['expected_location_count'],
                'confirmed_by'            => $user?->id,
                'confirmed_at'            => now(),
                'updated_by'              => $user?->id,
            ]);

            $this->syncWarehouseConfigStatus($structure->warehouse);
            AuditService::log('masters', $structure->configuration_code, 'confirm', null, $structure->fresh()->toArray(), 'Confirmed Location Structure');

            return $structure->fresh();
        });
    }

    public function activate(WarehouseLocationStructure $structure, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($structure, $user) {
            if (!in_array($structure->status, [WarehouseLocationStructure::STATUS_DRAFT, WarehouseLocationStructure::STATUS_CONFIRMED], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Structure must be Confirmed (or valid Draft) before activation.'],
                ]);
            }

            $structure->load(['warehouse', 'activeDetails']);
            $rawLevels = $structure->activeDetails->map(fn ($d) => $d->toArray())->all();
            $calc = $this->validateAndCalculate($structure->warehouse, $rawLevels, $user);

            // Prevent duplicate active structure on same warehouse by superseding previous active version
            WarehouseLocationStructure::where('warehouse_id', $structure->warehouse_id)
                ->where('id', '!=', $structure->id)
                ->where('status', WarehouseLocationStructure::STATUS_ACTIVE)
                ->update([
                    'status'     => WarehouseLocationStructure::STATUS_INACTIVE,
                    'updated_by' => $user?->id,
                ]);

            $structure->update([
                'status'                  => WarehouseLocationStructure::STATUS_ACTIVE,
                'total_levels'            => $calc['total_levels'],
                'expected_location_count' => $calc['expected_location_count'],
                'confirmed_by'            => $structure->confirmed_by ?: $user?->id,
                'confirmed_at'            => $structure->confirmed_at ?: now(),
                'activated_by'            => $user?->id,
                'activated_at'            => now(),
                'updated_by'              => $user?->id,
            ]);

            $this->syncWarehouseConfigStatus($structure->warehouse);
            AuditService::log('masters', $structure->configuration_code, 'activate', null, $structure->fresh()->toArray(), 'Activated Location Structure');

            return $structure->fresh();
        });
    }

    public function deactivate(WarehouseLocationStructure $structure, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($structure, $user) {
            $old = $structure->status;
            $structure->update([
                'status'     => WarehouseLocationStructure::STATUS_INACTIVE,
                'updated_by' => $user?->id,
            ]);
            $this->syncWarehouseConfigStatus($structure->warehouse);
            AuditService::log('masters', $structure->configuration_code, 'deactivate', ['status' => $old], ['status' => 'Inactive'], 'Deactivated Location Structure');

            return $structure->fresh();
        });
    }

    public function createNewVersion(WarehouseLocationStructure $source, ?User $user = null): WarehouseLocationStructure
    {
        return DB::transaction(function () use ($source, $user) {
            $source->load('details');
            $nextVer = (int) WarehouseLocationStructure::where('warehouse_id', $source->warehouse_id)->max('version_number') + 1;
            $wh = $source->warehouse;
            $cfgCode = 'LSC-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $wh->code)) . '-V' . $nextVer;
            if (WarehouseLocationStructure::where('configuration_code', $cfgCode)->exists()) {
                $cfgCode .= '-' . substr((string) uniqid(), -4);
            }

            $clone = WarehouseLocationStructure::create([
                'warehouse_id'            => $source->warehouse_id,
                'configuration_code'      => $cfgCode,
                'configuration_name'      => $source->configuration_name,
                'version_number'          => $nextVer,
                'effective_from'          => now()->toDateString(),
                'status'                  => WarehouseLocationStructure::STATUS_DRAFT,
                'total_levels'            => $source->total_levels,
                'expected_location_count' => $source->expected_location_count,
                'remarks'                 => 'Revised from V' . $source->version_number,
                'created_by'              => $user?->id,
                'updated_by'              => $user?->id,
            ]);

            foreach ($source->details as $d) {
                $isActive = ($d->status ?? 'Active') !== 'Inactive';
                $clone->details()->create([
                    'location_type_id'        => $d->location_type_id,
                    'parent_location_type_id' => $d->parent_location_type_id,
                    'hierarchy_sequence'      => $d->hierarchy_sequence,
                    'number_of_children'      => $d->number_of_children,
                    'location_code_prefix'    => $d->location_code_prefix,
                    'numbering_format'        => $d->numbering_format,
                    'starting_number'         => $d->starting_number,
                    'number_of_digits'        => $d->number_of_digits,
                    'separator'               => $d->separator,
                    'allow_inventory_storage' => $d->allow_inventory_storage,
                    'expected_count'          => $isActive ? $d->expected_count : 0,
                    'status'                  => $isActive ? 'Active' : 'Inactive',
                ]);
            }

            $this->syncWarehouseConfigStatus($wh);
            AuditService::log('masters', $clone->configuration_code, 'create_version', null, $clone->toArray(), "Cloned from V{$source->version_number}");

            return $clone->fresh(['details.locationType', 'details.parentLocationType']);
        });
    }

    /**
     * Build dynamic preview codes & expandable hierarchy tree summary without loading tens of thousands of nodes.
     */
    public function buildPreviewSummary(WarehouseLocationStructure $structure): array
    {
        $structure->loadMissing(['warehouse', 'activeDetails.locationType', 'activeDetails.parentLocationType']);
        $whCode = $structure->warehouse?->code ?? 'WH';
        $whName = $structure->warehouse?->name ?? '';
        $details = $structure->activeDetails->sortBy('hierarchy_sequence')->values();

        $sampleCodeByType = [];
        $levelSummaries = [];
        $nodesByParent = [];

        foreach ($details as $d) {
            $parentCode = $d->parent_location_type_id
                ? ($sampleCodeByType[$d->parent_location_type_id] ?? $whCode)
                : $whCode;

            $sep = $d->separator !== null ? $d->separator : '-';
            $start = max(1, (int) $d->starting_number);
            $children = max(0, (int) $d->number_of_children);
            $firstSegment = $d->formatSegment($start);
            $lastIndex = $start + max(0, $children - 1);
            $lastSegment = $d->formatSegment($lastIndex);

            $firstFullCode = $parentCode . $sep . $firstSegment;
            $secondFullCode = $children >= 2 ? ($parentCode . $sep . $d->formatSegment($start + 1)) : null;
            $lastFullCode = $parentCode . $sep . $lastSegment;

            $sampleCodes = [];
            if ($children > 0) {
                if ($children <= 4) {
                    for ($k = 0; $k < $children; $k++) {
                        $sampleCodes[] = $parentCode . $sep . $d->formatSegment($start + $k);
                    }
                } else {
                    $sampleCodes = [$firstFullCode, $secondFullCode, $lastFullCode];
                }
            }

            $sampleCodeByType[$d->location_type_id] = $firstFullCode;

            $summary = [
                'sequence'                => $d->hierarchy_sequence,
                'location_type_id'        => $d->location_type_id,
                'parent_location_type_id' => $d->parent_location_type_id,
                'location_type'           => $d->locationType?->name ?? 'Unknown',
                'location_type_code'      => $d->locationType?->code ?? '-',
                'parent_type'             => $d->parentLocationType?->name ?? 'Warehouse (Root)',
                'children_per_parent'     => $children,
                'expected_count'          => (int) $d->expected_count,
                'allow_inventory_storage' => (bool) $d->allow_inventory_storage,
                'sample_first_code'       => $firstFullCode,
                'sample_second_code'      => $secondFullCode,
                'sample_last_code'        => $lastFullCode,
                'sample_codes'            => $sampleCodes,
                'remaining_count'         => $children <= 4 ? 0 : max(0, $children - 3),
            ];

            $levelSummaries[] = $summary;
            $parentKey = (int) ($d->parent_location_type_id ?? 0);
            $nodesByParent[$parentKey][] = $summary;
        }

        $buildTreeNodes = function (int $parentKey) use (&$buildTreeNodes, $nodesByParent): array {
            $children = $nodesByParent[$parentKey] ?? [];
            foreach ($children as &$node) {
                $node['children'] = $buildTreeNodes((int) $node['location_type_id']);
            }
            return $children;
        };

        $issues = $this->collectStructureValidationIssues($structure, $details);

        return [
            'levels'              => $levelSummaries,
            'expected_total'      => (int) $structure->expected_location_count,
            'large_scale_warning' => (int) $structure->expected_location_count > self::LARGE_SCALE_WARNING_THRESHOLD,
            'validation'          => [
                'valid'  => empty($issues),
                'issues' => $issues,
            ],
            'tree'                => [
                'warehouse_code' => $whCode,
                'warehouse_name' => $whName,
                'total_levels'   => count($levelSummaries),
                'expected_total' => (int) $structure->expected_location_count,
                'children'       => $buildTreeNodes(0),
            ],
        ];
    }

    private function collectStructureValidationIssues(WarehouseLocationStructure $structure, $details): array
    {
        $issues = [];
        $wh = $structure->warehouse;
        if (!$wh || $wh->status !== 'Active') {
            $issues[] = 'Warehouse is not Active.';
        } elseif (!$wh->supportsDetailedLocationTracking()) {
            $issues[] = 'Warehouse does not have Detailed Location Tracking enabled.';
        }

        if ($details->isEmpty()) {
            $issues[] = 'At least one active storage hierarchy level is required.';
            return $issues;
        }

        $seen = [];
        $seq = 1;
        foreach ($details as $d) {
            $lt = $d->locationType;
            if (!$lt || $lt->status !== 'Active') {
                $issues[] = "Level {$seq}: Location Type is missing or Inactive.";
            }
            if (in_array((int) $d->location_type_id, $seen, true)) {
                $issues[] = "Level {$seq}: Duplicate Location Type '{$lt?->name}'.";
            }
            if ($seq === 1 && $d->parent_location_type_id !== null) {
                $issues[] = 'Level 1 must have Warehouse (Root) as parent.';
            }
            if ($d->parent_location_type_id !== null) {
                if (!in_array((int) $d->parent_location_type_id, $seen, true)) {
                    $issues[] = "Level {$seq}: Parent level must precede child level.";
                }
                if ($d->parentLocationType && !$d->parentLocationType->can_have_children) {
                    $issues[] = "Level {$seq}: Parent '{$d->parentLocationType->name}' cannot have children.";
                }
            }
            if ((int) $d->number_of_children < 1) {
                $issues[] = "Level {$seq}: Number of children must be >= 1.";
            }
            if (trim((string) $d->location_code_prefix) === '') {
                $issues[] = "Level {$seq}: Prefix is required.";
            }
            $seen[] = (int) $d->location_type_id;
            $seq++;
        }

        return $issues;
    }

    public function syncWarehouseConfigStatus(Warehouse $warehouse): void
    {
        $old = $warehouse->storage_configuration_status;
        $hasActiveOrConfirmed = WarehouseLocationStructure::where('warehouse_id', $warehouse->id)
            ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
            ->exists();

        if ($hasActiveOrConfirmed) {
            $newStatus = 'Configured';
        } elseif (WarehouseLocationStructure::where('warehouse_id', $warehouse->id)->where('status', WarehouseLocationStructure::STATUS_DRAFT)->exists()) {
            $newStatus = 'Draft';
        } else {
            $newStatus = 'Not Configured';
        }

        if ($old !== $newStatus) {
            $warehouse->storage_configuration_status = $newStatus;
            $warehouse->save();

            WarehouseConfigurationHistory::create([
                'warehouse_id'        => $warehouse->id,
                'configuration_field' => 'storage_configuration_status',
                'old_value'           => $old,
                'new_value'           => $newStatus,
                'change_reason'       => 'Synced from Location Structure Configuration',
                'changed_by'          => auth()->id(),
                'changed_at'          => now(),
            ]);
        }
    }
}
