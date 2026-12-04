<?php

namespace App\Services;

use App\Jobs\GenerateLocationsJob;
use App\Models\LocationGenerationError;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\StorageLocation;
use App\Models\StorageLocationAudit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Models\WarehouseLocationStructureDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkLocationGenerationService
{
    public const CHUNK_SIZE = 1000;

    /**
     * Validate inputs and compute preview level breakdown attributes.
     */
    private function resolvePreviewPayload(array $data): array
    {
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        if ($warehouse->status !== 'Active' || !$warehouse->supportsDetailedLocationTracking()) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Warehouse must be Active with Detailed Location Tracking enabled.'],
            ]);
        }

        $genType = $data['generation_type'] ?? 'Initial';
        $generateDescendants = $genType === 'Initial'
            ? true
            : (array_key_exists('generate_descendants', $data) && $data['generate_descendants'] !== null && $data['generate_descendants'] !== ''
                ? (bool) $data['generate_descendants']
                : true);

        $structure = null;
        if (!empty($data['structure_id'])) {
            $structure = WarehouseLocationStructure::with(['activeDetails.locationType', 'activeDetails.parentLocationType'])
                ->where('warehouse_id', $warehouse->id)
                ->findOrFail($data['structure_id']);

            if (!in_array($structure->status, [WarehouseLocationStructure::STATUS_CONFIRMED, WarehouseLocationStructure::STATUS_ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'structure_id' => ['Only Confirmed or Active Location Structure Configurations can generate locations.'],
                ]);
            }

            $inFlight = LocationGenerationLog::where('warehouse_id', $warehouse->id)
                ->where('structure_id', $structure->id)
                ->whereIn('status', ['Queued', 'Processing'])
                ->exists();
            if ($inFlight) {
                throw ValidationException::withMessages([
                    'structure_id' => ['A location generation process is already queued or running for this configuration.'],
                ]);
            }
        } elseif ($genType === 'Initial' || $generateDescendants) {
            throw ValidationException::withMessages([
                'structure_id' => ['Location Structure Configuration is required for Initial generation and when Generate Descendants is Yes.'],
            ]);
        }

        $rawScope = $data['generation_scope'] ?? null;
        if ($rawScope === 'Selected Parent') {
            $rawScope = 'Selected Parent Location';
        }

        if ($genType === 'Initial') {
            if ($rawScope !== null && $rawScope !== '' && $rawScope !== 'Full Configuration') {
                throw ValidationException::withMessages([
                    'generation_scope' => ['Initial Generation requires Full Configuration scope.'],
                ]);
            }
            $scope = 'Full Configuration';
        } else {
            $scope = ($rawScope !== null && $rawScope !== '')
                ? $rawScope
                : (!empty($data['target_parent_location_id']) ? 'Selected Parent Location' : 'Full Configuration');
        }

        $details = $structure ? $structure->activeDetails->sortBy('hierarchy_sequence')->values() : collect();

        if ($structure && $details->isEmpty() && ($genType === 'Initial' || $generateDescendants)) {
            throw ValidationException::withMessages([
                'structure_id' => ['Selected structure has no active hierarchy levels.'],
            ]);
        }

        $targetParent = null;
        $targetChildTypeId = null;
        $additionalCount = null;
        $startingNumber = null;
        $levelPreview = [];
        $expectedTotal = 0;
        $existingTotal = 0;
        $newTotal = 0;

        if ($genType === 'Initial') {
            $existingForStruct = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('structure_id', $structure->id)
                ->count();
            if ($existingForStruct > 0) {
                throw ValidationException::withMessages([
                    'generation_type' => ["Locations already exist ({$existingForStruct}) for this warehouse configuration version. Use Incremental Generation to add more locations without overwriting existing records."],
                ]);
            }

            foreach ($details as $d) {
                $expectedCnt = (int) $d->expected_count;
                $existingLevelCount = StorageLocation::where('warehouse_id', $warehouse->id)
                    ->where('structure_id', $structure->id)
                    ->where('location_type_id', $d->location_type_id)
                    ->count();
                $newCnt = max(0, $expectedCnt - $existingLevelCount);

                $levelPreview[] = [
                    'hierarchy_sequence'      => (int) $d->hierarchy_sequence,
                    'location_type_id'        => $d->location_type_id,
                    'location_type_name'      => $d->locationType?->name ?? 'Level ' . $d->hierarchy_sequence,
                    'parent_location_type_id' => $d->parent_location_type_id,
                    'parent_name'             => $d->parentLocationType?->name ?? 'Warehouse (Root)',
                    'children_per_parent'     => (int) $d->number_of_children,
                    'starting_number'         => (int) $d->starting_number,
                    'expected'                => $expectedCnt,
                    'existing'                => $existingLevelCount,
                    'new'                     => $newCnt,
                    'generated'               => 0,
                    'failed'                  => 0,
                ];
                $expectedTotal += $expectedCnt;
                $existingTotal += $existingLevelCount;
                $newTotal += $newCnt;
            }
        } else {
            // Incremental Generation (Selected Parent Location, or Full Configuration root-level additions)
            $additionalCount = (int) ($data['additional_count'] ?? 0);
            if ($additionalCount < 1) {
                throw ValidationException::withMessages([
                    'additional_count' => ['Number of Locations must be at least 1.'],
                ]);
            }

            if ($scope === 'Selected Parent Location') {
                if (empty($data['target_parent_location_id'])) {
                    throw ValidationException::withMessages([
                        'target_parent_location_id' => ['Parent Location is required when Generation Scope is Selected Parent Location.'],
                    ]);
                }

                $targetParent = StorageLocation::with('locationType')
                    ->where('warehouse_id', $warehouse->id)
                    ->where('status', 'Active')
                    ->findOrFail($data['target_parent_location_id']);

                if ($targetParent->locationType && !$targetParent->locationType->can_have_children) {
                    throw ValidationException::withMessages([
                        'target_parent_location_id' => ["Selected parent '{$targetParent->location_code}' does not permit child locations."],
                    ]);
                }

                $childLevels = $details->where('parent_location_type_id', $targetParent->location_type_id)->values();
                $firstChildDetail = null;

                if ($generateDescendants) {
                    if ($childLevels->isEmpty()) {
                        throw ValidationException::withMessages([
                            'target_parent_location_id' => ['Selected parent location has no configured child level in this structure.'],
                        ]);
                    }
                    $firstChildDetail = !empty($data['target_location_type_id'])
                        ? $childLevels->firstWhere('location_type_id', (int) $data['target_location_type_id'])
                        : $childLevels->first();

                    if (!$firstChildDetail) {
                        throw ValidationException::withMessages([
                            'target_location_type_id' => ['Invalid child location type for the selected parent.'],
                        ]);
                    }
                    $targetChildTypeId = $firstChildDetail->location_type_id;
                    $targetLocType = $firstChildDetail->locationType;
                } else {
                    if ($childLevels->isNotEmpty()) {
                        $firstChildDetail = !empty($data['target_location_type_id'])
                            ? $childLevels->firstWhere('location_type_id', (int) $data['target_location_type_id'])
                            : $childLevels->first();
                    }

                    if ($firstChildDetail) {
                        $targetChildTypeId = $firstChildDetail->location_type_id;
                        $targetLocType = $firstChildDetail->locationType;
                    } else {
                        if (empty($data['target_location_type_id'])) {
                            throw ValidationException::withMessages([
                                'target_location_type_id' => ['Location Type is required for Incremental addition.'],
                            ]);
                        }
                        $targetLocType = LocationType::where('status', 'Active')->findOrFail($data['target_location_type_id']);
                        if ((int) ($targetLocType->parent_location_type_id ?? 0) !== (int) ($targetParent->location_type_id ?? 0)) {
                            throw ValidationException::withMessages([
                                'target_location_type_id' => ["Location Type '{$targetLocType->name}' is not a valid child type for '{$targetParent->location_code}'."],
                            ]);
                        }
                        $targetChildTypeId = $targetLocType->id;
                    }
                }
            } else {
                $rootLevels = $details->whereNull('parent_location_type_id')->values();
                $firstChildDetail = null;

                if ($generateDescendants) {
                    $firstChildDetail = !empty($data['target_location_type_id'])
                        ? $rootLevels->firstWhere('location_type_id', (int) $data['target_location_type_id'])
                        : $rootLevels->first();

                    if (!$firstChildDetail) {
                        throw ValidationException::withMessages([
                            'target_location_type_id' => ['Please select a valid root-level location type or choose a parent location.'],
                        ]);
                    }
                    $targetChildTypeId = $firstChildDetail->location_type_id;
                    $targetLocType = $firstChildDetail->locationType;
                } else {
                    if ($rootLevels->isNotEmpty()) {
                        $firstChildDetail = !empty($data['target_location_type_id'])
                            ? $rootLevels->firstWhere('location_type_id', (int) $data['target_location_type_id'])
                            : $rootLevels->first();
                    }
                    if ($firstChildDetail) {
                        $targetChildTypeId = $firstChildDetail->location_type_id;
                        $targetLocType = $firstChildDetail->locationType;
                    } else {
                        if (empty($data['target_location_type_id'])) {
                            throw ValidationException::withMessages([
                                'target_location_type_id' => ['Location Type is required for Incremental addition.'],
                            ]);
                        }
                        $targetLocType = LocationType::where('status', 'Active')->findOrFail($data['target_location_type_id']);
                        if ($targetLocType->parent_location_type_id !== null) {
                            throw ValidationException::withMessages([
                                'target_location_type_id' => ["Location Type '{$targetLocType->name}' requires a parent location."],
                            ]);
                        }
                        $targetChildTypeId = $targetLocType->id;
                    }
                }
            }

            if ($targetLocType && !$targetLocType->allow_multiple_children && $additionalCount > 1) {
                throw ValidationException::withMessages([
                    'additional_count' => ["Location Type '{$targetLocType->name}' allows only 1 child under this parent."],
                ]);
            }

            $baseStart = $firstChildDetail ? max(1, (int) $firstChildDetail->starting_number) : 1;
            $existingUnderParent = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('location_type_id', $targetChildTypeId)
                ->when($targetParent, fn ($q) => $q->where('parent_location_id', $targetParent->id), fn ($q) => $q->whereNull('parent_location_id'))
                ->count();
            $startingNumber = $baseStart + $existingUnderParent;

            if (!$generateDescendants) {
                $existingCnt = StorageLocation::where('warehouse_id', $warehouse->id)
                    ->where('location_type_id', $targetChildTypeId)
                    ->when($structure, fn ($q) => $q->where('structure_id', $structure->id))
                    ->count();

                $levelPreview[] = [
                    'hierarchy_sequence'      => (int) ($firstChildDetail?->hierarchy_sequence ?? $targetLocType->hierarchy_sequence ?? 1),
                    'location_type_id'        => $targetChildTypeId,
                    'location_type_name'      => $targetLocType->name ?? 'Location',
                    'parent_location_type_id' => $targetParent?->location_type_id,
                    'parent_name'             => $targetParent?->locationType?->name ?? 'Warehouse (Root)',
                    'children_per_parent'     => $additionalCount,
                    'starting_number'         => $startingNumber,
                    'expected'                => $additionalCount,
                    'existing'                => $existingCnt,
                    'new'                     => $additionalCount,
                    'generated'               => 0,
                    'failed'                  => 0,
                ];
                $expectedTotal = $additionalCount;
                $existingTotal = $existingCnt;
                $newTotal = $additionalCount;
            } else {
                // Compute incremental counts recursively from targetChildTypeId downwards
                $countsByType = [$targetChildTypeId => $additionalCount];
                foreach ($details as $d) {
                    if ((int) $d->location_type_id === (int) $targetChildTypeId) {
                        $cnt = $additionalCount;
                    } elseif ($d->parent_location_type_id && isset($countsByType[$d->parent_location_type_id])) {
                        $cnt = $countsByType[$d->parent_location_type_id] * (int) $d->number_of_children;
                        $countsByType[$d->location_type_id] = $cnt;
                    } else {
                        continue;
                    }

                    $existingCnt = StorageLocation::where('warehouse_id', $warehouse->id)
                        ->where('structure_id', $structure->id)
                        ->where('location_type_id', $d->location_type_id)
                        ->count();
                    $newCnt = $cnt;

                    $levelPreview[] = [
                        'hierarchy_sequence'      => (int) $d->hierarchy_sequence,
                        'location_type_id'        => $d->location_type_id,
                        'location_type_name'      => $d->locationType?->name ?? 'Level ' . $d->hierarchy_sequence,
                        'parent_location_type_id' => $d->parent_location_type_id,
                        'parent_name'             => $d->parentLocationType?->name ?? 'Warehouse (Root)',
                        'children_per_parent'     => ((int) $d->location_type_id === (int) $targetChildTypeId) ? $additionalCount : (int) $d->number_of_children,
                        'starting_number'         => ((int) $d->location_type_id === (int) $targetChildTypeId) ? $startingNumber : (int) $d->starting_number,
                        'expected'                => $cnt,
                        'existing'                => $existingCnt,
                        'new'                     => $newCnt,
                        'generated'               => 0,
                        'failed'                  => 0,
                    ];
                    $expectedTotal += $cnt;
                    $existingTotal += $existingCnt;
                    $newTotal += $newCnt;
                }
            }
        }

        return [
            'warehouse_id'              => $warehouse->id,
            'structure_id'              => $structure?->id,
            'configuration_version'     => $structure?->version_number ?? 1,
            'generation_type'           => $genType,
            'generation_scope'          => $scope,
            'target_parent_location_id' => $targetParent?->id,
            'target_location_type_id'   => $targetChildTypeId,
            'additional_count'          => $additionalCount,
            'generate_descendants'      => $generateDescendants,
            'starting_number'           => $startingNumber,
            'expected_count'            => $expectedTotal,
            'existing_count'            => $existingTotal,
            'new_count'                 => $newTotal,
            'level_progress_json'       => $levelPreview,
        ];
    }

    /**
     * Validate and create a Preview generation log before starting execution.
     */
    public function createPreview(array $data, ?User $user = null): LocationGenerationLog
    {
        $payload = $this->resolvePreviewPayload($data);

        $log = LocationGenerationLog::create(array_merge($payload, [
            'generation_code' => LocationGenerationLog::generateNextCode(),
            'generated_count' => 0,
            'failed_count'    => 0,
            'status'          => 'Preview',
            'remarks'         => $data['remarks'] ?? null,
            'generated_by'    => $user?->id,
        ]));

        AuditService::log('masters', 'preview', $log->generation_code, null, $log->toArray(), 'Created bulk location generation preview');

        return $log;
    }

    /**
     * Update a bulk location generation log (full settings while Preview/Draft; remarks afterwards).
     */
    public function updatePreview(LocationGenerationLog $log, array $data, ?User $user = null): LocationGenerationLog
    {
        $oldValues = $log->toArray();

        if (in_array($log->status, ['Draft', 'Preview'], true)) {
            $payload = $this->resolvePreviewPayload($data);
            $log->update(array_merge($payload, [
                'remarks' => $data['remarks'] ?? null,
            ]));
        } else {
            $log->update([
                'remarks' => $data['remarks'] ?? null,
            ]);
        }

        $fresh = $log->fresh();
        AuditService::log('masters', 'update', $fresh->generation_code, $oldValues, $fresh->toArray(), 'Updated bulk location generation');

        return $fresh;
    }

    /**
     * Atomically lock and trigger generation execution via queue/job.
     */
    public function startGeneration(LocationGenerationLog $log): LocationGenerationLog
    {
        $updated = LocationGenerationLog::where('id', $log->id)
            ->whereIn('status', ['Draft', 'Preview'])
            ->update([
                'status'     => 'Queued',
                'started_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'status' => ['Generation already started or completed. Duplicate execution prevented.'],
            ]);
        }

        GenerateLocationsJob::dispatch($log->id);

        return $log->fresh();
    }

    /**
     * Execute top-down chunked batch location creation dynamically for any configured hierarchy.
     */
    public function executeGeneration(LocationGenerationLog $log): LocationGenerationLog
    {
        @set_time_limit(600);

        $log = LocationGenerationLog::with(['warehouse', 'structure.activeDetails.locationType'])
            ->findOrFail($log->id);

        if (!in_array($log->status, ['Queued', 'Preview', 'Draft', 'Processing'], true)) {
            return $log;
        }

        $log->update([
            'status'     => 'Processing',
            'started_at' => $log->started_at ?: now(),
        ]);

        $warehouse = $log->warehouse;
        $structure = $log->structure;
        $details = $structure
            ? $structure->activeDetails->sortBy('hierarchy_sequence')->keyBy('location_type_id')
            : collect();
        $levelProgress = $log->level_progress_json ?: [];
        $totalGenerated = 0;
        $totalFailed = 0;
        $generateDescendants = $log->generation_type === 'Initial' ? true : (bool) ($log->generate_descendants ?? true);

        try {
            $newParentIdsByLevel = [];

            foreach ($levelProgress as $lvlIdx => &$lvlMeta) {
                if (!$generateDescendants && $lvlIdx > 0) {
                    continue;
                }

                $typeId = (int) $lvlMeta['location_type_id'];
                /** @var WarehouseLocationStructureDetail|null $detail */
                $detail = $details->get($typeId);

                if (!$detail) {
                    if ($log->generation_type === 'Incremental' && $lvlIdx === 0) {
                        $locType = LocationType::find($typeId);
                        if (!$locType) {
                            continue;
                        }
                        $detail = $this->buildFallbackDetailFromType($locType);
                    } else {
                        continue;
                    }
                }

                $log->update(['current_location_type' => $lvlMeta['location_type_name'] ?? '']);
                $isFirstTargetLevel = $lvlIdx === 0;
                $creationType = $log->generation_type === 'Incremental' ? 'Incremental' : 'Bulk';

                // Determine parent batch source for this level
                if ($log->generation_type === 'Incremental' && $isFirstTargetLevel) {
                    $parents = $this->resolveIncrementalRootParents($log, $warehouse);
                    $childrenCount = (int) $log->additional_count;
                    [$genCnt, $failCnt, $createdIds] = $this->generateChildrenForParents(
                        $log,
                        $warehouse,
                        $detail,
                        $parents,
                        $childrenCount,
                        $creationType,
                        true
                    );
                    $newParentIdsByLevel[$typeId] = $createdIds;
                } elseif ($detail->parent_location_type_id === null) {
                    // Initial root level under Warehouse
                    $parents = collect([[
                        'id'   => null,
                        'code' => $warehouse->code,
                        'path' => $warehouse->code,
                    ]]);
                    [$genCnt, $failCnt, $createdIds] = $this->generateChildrenForParents(
                        $log,
                        $warehouse,
                        $detail,
                        $parents,
                        (int) $detail->number_of_children,
                        $creationType,
                        false
                    );
                    $newParentIdsByLevel[$typeId] = $createdIds;
                } else {
                    $parentTypeId = (int) $detail->parent_location_type_id;
                    $genCnt = 0;
                    $failCnt = 0;
                    $allCreatedForLevel = [];

                    if ($log->generation_type === 'Incremental') {
                        $restrictedParentIds = $newParentIdsByLevel[$parentTypeId] ?? [];
                        foreach (array_chunk($restrictedParentIds, 200) as $idChunk) {
                            $parents = StorageLocation::whereIn('id', $idChunk)
                                ->orderBy('id')
                                ->get(['id', 'location_code', 'hierarchy_path'])
                                ->map(fn ($p) => [
                                    'id'   => $p->id,
                                    'code' => $p->location_code,
                                    'path' => $p->hierarchy_path ?: $p->location_code,
                                ]);
                            [$cGen, $cFail, $cIds] = $this->generateChildrenForParents(
                                $log,
                                $warehouse,
                                $detail,
                                $parents,
                                (int) $detail->number_of_children,
                                $creationType,
                                false
                            );
                            $genCnt += $cGen;
                            $failCnt += $cFail;
                            array_push($allCreatedForLevel, ...$cIds);
                        }
                        $newParentIdsByLevel[$typeId] = $allCreatedForLevel;
                    } else {
                        // Stream parents from DB in chunks so memory stays tiny even at 60,700 rows
                        StorageLocation::where('warehouse_id', $warehouse->id)
                            ->where('structure_id', $structure->id)
                            ->where('location_type_id', $parentTypeId)
                            ->where('status', 'Active')
                            ->orderBy('id')
                            ->select(['id', 'location_code', 'hierarchy_path'])
                            ->chunkById(200, function ($parentRows) use (
                                $log, $warehouse, $detail, $creationType, &$genCnt, &$failCnt
                            ) {
                                $parents = $parentRows->map(fn ($p) => [
                                    'id'   => $p->id,
                                    'code' => $p->location_code,
                                    'path' => $p->hierarchy_path ?: $p->location_code,
                                ]);
                                [$cGen, $cFail] = $this->generateChildrenForParents(
                                    $log,
                                    $warehouse,
                                    $detail,
                                    $parents,
                                    (int) $detail->number_of_children,
                                    $creationType,
                                    false
                                );
                                $genCnt += $cGen;
                                $failCnt += $cFail;
                            });
                    }
                }

                $lvlMeta['generated'] = $genCnt;
                $lvlMeta['failed'] = $failCnt;
                $totalGenerated += $genCnt;
                $totalFailed += $failCnt;

                $log->update([
                    'generated_count'     => $totalGenerated,
                    'failed_count'        => $totalFailed,
                    'level_progress_json' => $levelProgress,
                ]);
            }
            unset($lvlMeta);

            $finalStatus = $totalFailed === 0
                ? 'Completed'
                : ($totalGenerated > 0 ? 'Partially Failed' : 'Failed');

            $log->update([
                'status'                => $finalStatus,
                'generated_count'       => $totalGenerated,
                'failed_count'          => $totalFailed,
                'level_progress_json'   => $levelProgress,
                'current_location_type' => null,
                'completed_at'          => now(),
            ]);

            if ($structure && $structure->status === WarehouseLocationStructure::STATUS_CONFIRMED) {
                $structure->update([
                    'status'       => WarehouseLocationStructure::STATUS_ACTIVE,
                    'activated_by' => $log->generated_by,
                    'activated_at' => now(),
                ]);
            }
            app(LocationStructureService::class)->syncWarehouseConfigStatus($warehouse);

            AuditService::log('masters', 'generate', $log->generation_code, null, [
                'status'    => $finalStatus,
                'generated' => $totalGenerated,
                'failed'    => $totalFailed,
            ], "Location generation {$finalStatus}");

            return $log->fresh();
        } catch (\Throwable $e) {
            $log->update([
                'status'        => $totalGenerated > 0 ? 'Partially Failed' : 'Failed',
                'error_summary' => $e->getMessage(),
                'completed_at'  => now(),
            ]);
            throw $e;
        }
    }

    private function buildFallbackDetailFromType(LocationType $locType): WarehouseLocationStructureDetail
    {
        $detail = new WarehouseLocationStructureDetail([
            'location_type_id'        => $locType->id,
            'parent_location_type_id' => $locType->parent_location_type_id,
            'hierarchy_sequence'      => (int) ($locType->hierarchy_sequence ?? 1),
            'number_of_children'      => 1,
            'location_code_prefix'    => $locType->default_numbering_prefix ?: strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $locType->code), 0, 3)),
            'numbering_format'        => $locType->default_numbering_format ?? 'NUMERIC_PADDED',
            'starting_number'         => 1,
            'number_of_digits'        => (int) ($locType->default_digits ?? 2),
            'separator'               => $locType->default_separator ?? '-',
            'allow_inventory_storage' => (bool) $locType->allow_inventory_storage,
        ]);
        $detail->setRelation('locationType', $locType);

        return $detail;
    }

    /**
     * Safely retry only unresolved failed records without creating duplicates.
     */
    public function retryFailed(LocationGenerationLog $log, ?User $user = null): array
    {
        $unresolved = LocationGenerationError::where('generation_id', $log->id)
            ->where('resolved', false)
            ->orderBy('id')
            ->get();

        if ($unresolved->isEmpty()) {
            return ['resolved' => 0, 'still_failed' => 0];
        }

        $resolvedCnt = 0;
        $stillFailedCnt = 0;
        $now = now();

        foreach ($unresolved as $err) {
            if (!$err->expected_location_code) {
                $stillFailedCnt++;
                continue;
            }

            $exists = StorageLocation::where('warehouse_id', $log->warehouse_id)
                ->where('location_code', $err->expected_location_code)
                ->exists();

            if ($exists) {
                // Already present — mark resolved without inserting duplicate
                $err->update(['resolved' => true]);
                $resolvedCnt++;
                continue;
            }

            try {
                $locId = DB::table('storage_locations')->insertGetId([
                    'location_code'         => $err->expected_location_code,
                    'name'                  => $err->location_name ?: $err->expected_location_code,
                    'warehouse_id'          => $log->warehouse_id,
                    'location_type_id'      => $err->location_type_id,
                    'parent_location_id'    => $err->parent_location_id,
                    'structure_id'          => $log->structure_id,
                    'configuration_version' => $log->configuration_version,
                    'generation_id'         => $log->id,
                    'creation_type'         => $log->generation_type === 'Incremental' ? 'Incremental' : 'Bulk',
                    'hierarchy_path'        => $err->hierarchy_path,
                    'is_inventory_storage'  => (bool) $err->is_inventory_storage,
                    'status'                => 'Active',
                    'created_by'            => $user?->id,
                    'updated_by'            => $user?->id,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);
                StorageLocationAudit::create([
                    'storage_location_id' => $locId,
                    'action_type'         => 'Retry Generate',
                    'field_name'          => 'location_code',
                    'updated_value'       => $err->expected_location_code,
                    'reason'              => $log->remarks ?: 'Retry failed location generation',
                    'reference_id'        => $log->generation_code,
                    'modified_by'         => $user?->id,
                    'modified_at'         => $now,
                ]);
                $err->update(['resolved' => true]);
                $resolvedCnt++;
            } catch (\Throwable $ex) {
                $err->update(['error_message' => $ex->getMessage(), 'failed_at' => now()]);
                $stillFailedCnt++;
            }
        }

        $log->increment('generated_count', $resolvedCnt);
        $log->update([
            'failed_count' => $stillFailedCnt,
            'status'       => $stillFailedCnt === 0 ? 'Completed' : 'Partially Failed',
            'completed_at' => now(),
        ]);

        return ['resolved' => $resolvedCnt, 'still_failed' => $stillFailedCnt];
    }

    private function resolveIncrementalRootParents(LocationGenerationLog $log, Warehouse $warehouse): Collection
    {
        if ($log->target_parent_location_id) {
            $p = StorageLocation::findOrFail($log->target_parent_location_id);
            return collect([[
                'id'   => $p->id,
                'code' => $p->location_code,
                'path' => $p->hierarchy_path ?: $p->location_code,
            ]]);
        }

        return collect([[
            'id'   => null,
            'code' => $warehouse->code,
            'path' => $warehouse->code,
        ]]);
    }

    /**
     * Generate children in chunked inserts, returning [generatedCount, failedCount, createdIds].
     */
    private function generateChildrenForParents(
        LocationGenerationLog $log,
        Warehouse $warehouse,
        WarehouseLocationStructureDetail $detail,
        Collection $parents,
        int $countPerParent,
        string $creationType,
        bool $continueSequenceFromExisting
    ): array {
        $sep = $detail->separator !== null ? $detail->separator : '-';
        $typeName = $detail->locationType?->name ?? 'Location';
        $now = now();
        $rowsBuffer = [];
        $generated = 0;
        $failed = 0;
        $createdIds = [];

        foreach ($parents as $parent) {
            $offsetStart = 0;
            if ($continueSequenceFromExisting) {
                $existingUnderParent = StorageLocation::where('warehouse_id', $warehouse->id)
                    ->where('location_type_id', $detail->location_type_id)
                    ->when($parent['id'], fn ($q) => $q->where('parent_location_id', $parent['id']), fn ($q) => $q->whereNull('parent_location_id'))
                    ->count();
                $offsetStart = $existingUnderParent;
            }

            for ($i = 0; $i < $countPerParent; $i++) {
                $seqNum = (int) $detail->starting_number + $offsetStart + $i;
                $segment = $detail->formatSegment($seqNum);
                $fullCode = $parent['code'] . $sep . $segment;
                $path = $parent['path'] . ' > ' . $fullCode;

                $rowsBuffer[] = [
                    'location_code'         => $fullCode,
                    'name'                  => "{$typeName} {$segment}",
                    'warehouse_id'          => $warehouse->id,
                    'location_type_id'      => $detail->location_type_id,
                    'parent_location_id'    => $parent['id'],
                    'structure_id'          => $log->structure_id,
                    'configuration_version' => $log->configuration_version,
                    'generation_id'         => $log->id,
                    'creation_type'         => $creationType,
                    'hierarchy_path'        => $path,
                    'is_inventory_storage'  => (bool) $detail->allow_inventory_storage,
                    'status'                => 'Active',
                    'created_by'            => $log->generated_by,
                    'updated_by'            => $log->generated_by,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ];

                if (count($rowsBuffer) >= self::CHUNK_SIZE) {
                    [$ins, $fl, $ids] = $this->flushBatch($log, $warehouse->id, $rowsBuffer, $creationType === 'Incremental');
                    $generated += $ins;
                    $failed += $fl;
                    if ($creationType === 'Incremental') {
                        array_push($createdIds, ...$ids);
                    }
                    $rowsBuffer = [];
                    $log->increment('generated_count', $ins);
                    if ($fl > 0) {
                        $log->increment('failed_count', $fl);
                    }
                }
            }
        }

        if (!empty($rowsBuffer)) {
            [$ins, $fl, $ids] = $this->flushBatch($log, $warehouse->id, $rowsBuffer, $creationType === 'Incremental');
            $generated += $ins;
            $failed += $fl;
            if ($creationType === 'Incremental') {
                array_push($createdIds, ...$ids);
            }
        }

        return [$generated, $failed, $createdIds];
    }

    private function flushBatch(LocationGenerationLog $log, int $warehouseId, array $rows, bool $collectIds): array
    {
        $codes = array_column($rows, 'location_code');
        $existingCodes = DB::table('storage_locations')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('location_code', $codes)
            ->pluck('location_code')
            ->flip()
            ->all();

        $toInsert = [];
        $failed = 0;

        foreach ($rows as $r) {
            if (isset($existingCodes[$r['location_code']])) {
                // Skip already-existing code safely or log duplicate if different generation attempted collision
                LocationGenerationError::create([
                    'generation_id'          => $log->id,
                    'location_type_id'       => $r['location_type_id'],
                    'parent_location_id'     => $r['parent_location_id'],
                    'expected_location_code' => $r['location_code'],
                    'location_name'          => $r['name'],
                    'hierarchy_path'         => $r['hierarchy_path'],
                    'is_inventory_storage'   => $r['is_inventory_storage'],
                    'error_message'          => "Duplicate location code '{$r['location_code']}' already exists in warehouse.",
                    'resolved'               => false,
                    'failed_at'              => now(),
                ]);
                $failed++;
                continue;
            }
            $existingCodes[$r['location_code']] = true;
            $toInsert[] = $r;
        }

        if (empty($toInsert)) {
            return [0, $failed, []];
        }

        DB::table('storage_locations')->insert($toInsert);

        $insertedCodes = array_column($toInsert, 'location_code');
        $insertedByCode = DB::table('storage_locations')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('location_code', $insertedCodes)
            ->pluck('id', 'location_code');

        $now = now();
        $actionLabel = $log->generation_type === 'Incremental' ? 'Incremental Generate' : 'Bulk Generate';
        $reason = $log->remarks ?: ($log->generation_type . ' generation');
        $auditRows = [];
        foreach ($toInsert as $insRow) {
            $locId = $insertedByCode[$insRow['location_code']] ?? null;
            if (!$locId) {
                continue;
            }
            $auditRows[] = [
                'storage_location_id' => $locId,
                'action_type'         => $actionLabel,
                'field_name'          => 'location_code',
                'previous_value'      => null,
                'updated_value'       => $insRow['location_code'],
                'reason'              => $reason,
                'reference_id'        => $log->generation_code,
                'modified_by'         => $log->generated_by,
                'modified_at'         => $now,
            ];
        }
        if (!empty($auditRows)) {
            foreach (array_chunk($auditRows, 500) as $auditChunk) {
                DB::table('storage_location_audits')->insert($auditChunk);
            }
        }

        $ids = $collectIds ? $insertedByCode->values()->all() : [];

        return [count($toInsert), $failed, $ids];
    }
}
