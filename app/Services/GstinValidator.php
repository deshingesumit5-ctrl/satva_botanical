<?php

namespace App\Services;

use App\Models\StateMaster;

class GstinValidator
{
    public const GSTIN_REGEX = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/';

    /**
     * Validate a 15-character GSTIN and ensure its first 2 digits match the
     * GST State Code of the chosen State Master record.
     *
     * @return string|null  Error message or null when valid
     */
    public static function validateAgainstState(?string $gstin, ?int $stateId): ?string
    {
        $clean = strtoupper(trim((string) $gstin));
        if ($clean === '') {
            return null;
        }

        if (strlen($clean) !== 15 || !preg_match(self::GSTIN_REGEX, $clean)) {
            return "GSTIN '{$clean}' must be a valid 15-character Indian GSTIN (e.g. 27AABCU9603R1ZM).";
        }

        if (!$stateId) {
            return 'Please select a GST Registration State for this GSTIN.';
        }

        $state = StateMaster::find($stateId);
        if (!$state) {
            return 'Selected GST Registration State does not exist.';
        }

        $prefix = substr($clean, 0, 2);
        $stateCode = trim((string) $state->gst_state_code);

        if ($prefix !== $stateCode) {
            return "GSTIN prefix '{$prefix}' does not match GST State Code '{$stateCode}' for {$state->state_name}.";
        }

        return null;
    }

    /**
     * Validate an array of registration repeater rows and populate errors on $validator.
     */
    public static function validateRegistrationRows($validator, array $rows, string $fieldPrefix = 'gst_registrations'): void
    {
        $seen = [];
        foreach ($rows as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $gstin = strtoupper(trim((string) ($row['gstin'] ?? '')));
            $stateId = !empty($row['state_id']) ? (int) $row['state_id'] : null;

            if ($gstin === '' && !$stateId) {
                continue;
            }

            if ($gstin === '') {
                $validator->errors()->add("{$fieldPrefix}.{$idx}.gstin", 'GSTIN is required when adding a GST registration.');
                continue;
            }

            if (isset($seen[$gstin])) {
                $validator->errors()->add("{$fieldPrefix}.{$idx}.gstin", "Duplicate GSTIN '{$gstin}' in registrations list.");
            }
            $seen[$gstin] = true;

            $err = self::validateAgainstState($gstin, $stateId);
            if ($err) {
                $validator->errors()->add("{$fieldPrefix}.{$idx}.gstin", $err);
            }
        }
    }
}
