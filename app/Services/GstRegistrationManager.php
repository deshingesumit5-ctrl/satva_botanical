<?php

namespace App\Services;

use App\Models\StateMaster;
use Illuminate\Database\Eloquent\Model;

class GstRegistrationManager
{
    /**
     * Resolve a legacy state text/code to StateMaster id when caller submits 'state' without 'state_id'.
     */
    public static function resolveStateId(?int $stateId, ?string $legacyState): ?int
    {
        if ($stateId) {
            return $stateId;
        }
        $clean = trim((string) $legacyState);
        if ($clean === '') {
            return null;
        }

        return StateMaster::query()
            ->whereRaw('LOWER(TRIM(state_name)) = ?', [mb_strtolower($clean)])
            ->orWhere('gst_state_code', $clean)
            ->value('id');
    }

    /**
     * Sync party/company GST registrations and keep parent gst_registered & primary gstin column aligned.
     *
     * @param  array<int, array<string, mixed>>|null  $submittedRows
     */
    public static function sync(
        Model $owner,
        string $relationName,
        ?array $submittedRows,
        bool $gstRegistered,
        ?string $legacyGstin = null,
        ?int $fallbackStateId = null,
        ?string $fallbackAddress = null
    ): void {
        if ($submittedRows === null) {
            // Caller did not submit gst_registrations repeater (e.g. partial API/legacy update).
            // Sync only if legacy single gstin was explicitly provided and owner has no rows yet, or update default row.
            $cleanLegacy = strtoupper(trim((string) $legacyGstin));
            if ($cleanLegacy !== '') {
                $stateId = self::resolveStateIdFromGstin($cleanLegacy, $fallbackStateId);
                $existingDefault = $owner->$relationName()->orderByDesc('is_default')->orderBy('id')->first();
                if ($existingDefault) {
                    $existingDefault->update([
                        'gstin'    => $cleanLegacy,
                        'state_id' => $stateId ?? $existingDefault->state_id,
                        'status'   => 'Active',
                    ]);
                } else {
                    $owner->$relationName()->create([
                        'gstin'                => $cleanLegacy,
                        'state_id'             => $stateId,
                        'registration_address' => $fallbackAddress,
                        'status'               => 'Active',
                        'is_default'           => true,
                    ]);
                }
                $owner->forceFill(['gst_registered' => true, 'gstin' => $cleanLegacy])->saveQuietly();
            }
            return;
        }

        $rows = [];
        foreach ($submittedRows as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $gstin = strtoupper(trim((string) ($row['gstin'] ?? '')));
            if ($gstin === '') {
                continue;
            }
            $rows[] = [
                'id'                   => !empty($row['id']) ? (int) $row['id'] : null,
                'gstin'                => $gstin,
                'state_id'             => !empty($row['state_id']) ? (int) $row['state_id'] : self::resolveStateIdFromGstin($gstin),
                'registration_address' => isset($row['registration_address']) ? trim((string) $row['registration_address']) : null,
                'effective_date'       => !empty($row['effective_date']) ? $row['effective_date'] : null,
                'status'               => in_array(($row['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? $row['status'] : 'Active',
                'is_default'           => filter_var($row['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        if (!$gstRegistered && empty($rows)) {
            $owner->$relationName()->delete();
            $owner->forceFill(['gst_registered' => false, 'gstin' => null])->saveQuietly();
            return;
        }

        // Enforce single active default when active rows exist
        $hasActiveDefault = false;
        foreach ($rows as &$r) {
            if ($r['status'] === 'Active' && $r['is_default'] && !$hasActiveDefault) {
                $hasActiveDefault = true;
            } else {
                $r['is_default'] = false;
            }
        }
        unset($r);

        if (!$hasActiveDefault) {
            foreach ($rows as &$r) {
                if ($r['status'] === 'Active') {
                    $r['is_default'] = true;
                    break;
                }
            }
            unset($r);
        }

        $owner->$relationName()->delete();
        $defaultGstin = null;
        foreach ($rows as $r) {
            unset($r['id']);
            $owner->$relationName()->create($r);
            if ($r['is_default'] && $r['status'] === 'Active') {
                $defaultGstin = $r['gstin'];
            }
        }

        if (!$defaultGstin && !empty($rows)) {
            $firstActive = collect($rows)->firstWhere('status', 'Active');
            $defaultGstin = $firstActive['gstin'] ?? $rows[0]['gstin'];
        }

        $owner->forceFill([
            'gst_registered' => $gstRegistered || count($rows) > 0,
            'gstin'          => $defaultGstin,
        ])->saveQuietly();
    }

    public static function resolveStateIdFromGstin(string $gstin, ?int $fallbackStateId = null): ?int
    {
        $prefix = substr(strtoupper(trim($gstin)), 0, 2);
        if (strlen($prefix) === 2 && ctype_digit($prefix)) {
            $id = StateMaster::where('gst_state_code', $prefix)->value('id');
            if ($id) {
                return $id;
            }
        }
        return $fallbackStateId;
    }

    /**
     * Build a map keyed by party foreign-key ID of active GST registrations for dropdown selectors.
     */
    public static function activeRegistrationsMap(string $registrationClass, string $foreignKey, ?int $includeRegId = null): array
    {
        $rows = $registrationClass::with('state')
            ->where(function ($q) use ($includeRegId) {
                $q->where('status', 'Active');
                if ($includeRegId) {
                    $q->orWhere('id', $includeRegId);
                }
            })
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $map = [];
        foreach ($rows as $reg) {
            $map[(string) $reg->{$foreignKey}][] = [
                'id'         => $reg->id,
                'gstin'      => $reg->gstin,
                'state_id'   => $reg->state_id,
                'state_code' => $reg->state?->gst_state_code ?? '',
                'state_name' => $reg->state?->state_name ?? '',
                'is_default' => (bool) $reg->is_default,
            ];
        }
        return $map;
    }
}
