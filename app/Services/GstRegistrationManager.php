<?php

namespace App\Services;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\StateMaster;
use App\Models\SupplierGstRegistration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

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
     * Preserves transaction-referenced rows (deactivates instead of deleting).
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
        ?string $fallbackAddress = null,
        array $uploadedCertificates = []
    ): void {
        if ($submittedRows === null) {
            $cleanLegacy = strtoupper(trim((string) $legacyGstin));
            if ($cleanLegacy !== '') {
                $stateId = self::resolveStateIdFromGstin($cleanLegacy, $fallbackStateId);
                $stateCode = $stateId ? StateMaster::where('id', $stateId)->value('gst_state_code') : null;
                $existingDefault = $owner->$relationName()->orderByDesc('is_default')->orderBy('id')->first();
                if ($existingDefault) {
                    $existingDefault->update([
                        'gstin'    => $cleanLegacy,
                        'state_id' => $stateId ?? $existingDefault->state_id,
                        'status'   => 'Active',
                    ]);
                } else {
                    $payload = [
                        'gstin'                => $cleanLegacy,
                        'state_id'             => $stateId,
                        'registration_address' => $fallbackAddress,
                        'status'               => 'Active',
                        'is_default'           => true,
                    ];
                    if ($owner instanceof \App\Models\Supplier) {
                        $payload['gst_state_code'] = $stateCode;
                        $payload['gst_status'] = 'Active';
                        $payload['registration_type'] = 'Regular';
                        $payload['verification_status'] = 'Pending';
                        $payload['created_by'] = Auth::id();
                        $payload['updated_by'] = Auth::id();
                    }
                    $owner->$relationName()->create($payload);
                }
                $owner->forceFill(['gst_registered' => true, 'gstin' => $cleanLegacy])->saveQuietly();
            }
            return;
        }

        $isSupplier = $owner instanceof \App\Models\Supplier;
        $stateCodes = StateMaster::pluck('gst_state_code', 'id');

        $rows = [];
        foreach ($submittedRows as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $gstin = strtoupper(trim((string) ($row['gstin'] ?? '')));
            if ($gstin === '') {
                continue;
            }
            $stateId = !empty($row['state_id']) ? (int) $row['state_id'] : self::resolveStateIdFromGstin($gstin);
            $gstStatus = $row['gst_status'] ?? ($row['status'] ?? 'Active');
            if (!in_array($gstStatus, ['Active', 'Inactive', 'Expired', 'Cancelled', 'Suspended'], true)) {
                $gstStatus = 'Active';
            }
            $effFrom = !empty($row['effective_from']) ? $row['effective_from'] : (!empty($row['effective_date']) ? $row['effective_date'] : null);

            $item = [
                'id'                   => !empty($row['id']) ? (int) $row['id'] : null,
                'gstin'                => $gstin,
                'state_id'             => $stateId,
                'registration_address' => isset($row['registration_address']) ? trim((string) $row['registration_address']) : null,
                'effective_date'       => $effFrom,
                'status'               => $gstStatus === 'Active' ? 'Active' : 'Inactive',
                'is_default'           => filter_var($row['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];

            if ($isSupplier) {
                $item['registration_type'] = $row['registration_type'] ?? 'Regular';
                $item['gst_state_code'] = $stateId ? ($stateCodes[$stateId] ?? null) : null;
                $item['gst_pincode'] = isset($row['gst_pincode']) ? trim((string) $row['gst_pincode']) : null;
                $item['effective_from'] = $effFrom;
                $item['effective_to'] = !empty($row['effective_to']) ? $row['effective_to'] : null;
                $item['verification_status'] = $row['verification_status'] ?? 'Pending';
                $item['remarks'] = isset($row['remarks']) ? trim((string) $row['remarks']) : null;
                $item['gst_status'] = $gstStatus;
                if (!empty($uploadedCertificates[$idx])) {
                    $item['certificate_path'] = $uploadedCertificates[$idx];
                } elseif (!empty($row['existing_certificate_path'])) {
                    $item['certificate_path'] = $row['existing_certificate_path'];
                }
            }

            $rows[] = $item;
        }

        if (!$gstRegistered && empty($rows)) {
            if ($isSupplier) {
                self::deactivateOrDeleteSupplierRegistrations($owner, []);
            } else {
                $owner->$relationName()->delete();
            }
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

        if ($isSupplier) {
            $keptIds = [];
            $defaultGstin = null;
            foreach ($rows as $r) {
                $id = $r['id'];
                unset($r['id']);
                $r['updated_by'] = Auth::id();
                if ($id && ($existing = $owner->$relationName()->where('id', $id)->first())) {
                    $existing->update($r);
                    $keptIds[] = $existing->id;
                } else {
                    $r['created_by'] = Auth::id();
                    $created = $owner->$relationName()->create($r);
                    $keptIds[] = $created->id;
                }
                if ($r['is_default'] && $r['status'] === 'Active') {
                    $defaultGstin = $r['gstin'];
                }
            }
            self::deactivateOrDeleteSupplierRegistrations($owner, $keptIds);
        } else {
            $owner->$relationName()->delete();
            $defaultGstin = null;
            foreach ($rows as $r) {
                unset($r['id']);
                $owner->$relationName()->create($r);
                if ($r['is_default'] && $r['status'] === 'Active') {
                    $defaultGstin = $r['gstin'];
                }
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

    /**
     * Protect GST registrations referenced by PO/Purchase Invoice from deletion; deactivate them instead.
     */
    protected static function deactivateOrDeleteSupplierRegistrations(\App\Models\Supplier $supplier, array $keptIds): void
    {
        $removed = $supplier->gstRegistrations()->when(!empty($keptIds), fn ($q) => $q->whereNotIn('id', $keptIds))->get();
        foreach ($removed as $reg) {
            $inUse = PurchaseOrder::where('party_gst_registration_id', $reg->id)->exists()
                || PurchaseInvoice::where('party_gst_registration_id', $reg->id)->exists();
            if ($inUse) {
                $reg->update([
                    'status'     => 'Inactive',
                    'gst_status' => 'Inactive',
                    'is_default' => false,
                    'updated_by' => Auth::id(),
                ]);
            } else {
                $reg->delete();
            }
        }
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
     * Build a map keyed by party foreign-key ID of active (and effective) GST registrations for dropdown selectors.
     */
    public static function activeRegistrationsMap(string $registrationClass, string $foreignKey, ?int $includeRegId = null): array
    {
        $today = now()->toDateString();
        $isSupplierReg = $registrationClass === SupplierGstRegistration::class;

        $rows = $registrationClass::with('state')
            ->where(function ($q) use ($includeRegId, $today, $isSupplierReg) {
                $q->where(function ($act) use ($today, $isSupplierReg) {
                    $act->where('status', 'Active');
                    if ($isSupplierReg) {
                        $act->where(function ($s) {
                            $s->whereNull('gst_status')->orWhere('gst_status', 'Active');
                        });
                        $act->where(function ($f) use ($today) {
                            $f->whereNull('effective_from')->orWhere('effective_from', '<=', $today);
                        });
                        $act->where(function ($t) use ($today) {
                            $t->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
                        });
                    }
                });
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
