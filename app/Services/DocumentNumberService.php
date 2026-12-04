<?php

namespace App\Services;

use App\Models\DocumentNumbering;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Preview the next document number without incrementing sequence state.
     */
    public function preview(string $documentType): string
    {
        $config = DocumentNumbering::where('document_type', $documentType)->first();

        if (!$config) {
            $prefix = strtoupper(substr($documentType, 0, 3));
            return $this->formatNumber($prefix, 1, '{PREFIX}/{FY}/{NUM}');
        }

        $nextNumber = ($config->current_number > 0) ? $config->current_number + 1 : $config->starting_number;

        return $this->formatNumber($config->prefix, $nextNumber, $config->number_format);
    }

    /**
     * Generate an atomic, unique document number with lockForUpdate.
     */
    public function generate(string $documentType): string
    {
        return DB::transaction(function () use ($documentType) {
            $config = DocumentNumbering::where('document_type', $documentType)
                ->lockForUpdate()
                ->first();

            if (!$config) {
                // Auto create fallback default if not seeded
                $prefix = strtoupper(substr($documentType, 0, 3));
                $config = DocumentNumbering::create([
                    'document_type' => $documentType,
                    'prefix' => $prefix,
                    'starting_number' => 1,
                    'current_number' => 0,
                    'financial_year_reset' => true,
                    'number_format' => '{PREFIX}/{FY}/{NUM}',
                    'status' => 'Active',
                ]);
                $config = DocumentNumbering::where('document_type', $documentType)->lockForUpdate()->first();
            }

            $nextNumber = ($config->current_number > 0) ? $config->current_number + 1 : $config->starting_number;
            $config->current_number = $nextNumber;
            $config->save();

            return $this->formatNumber($config->prefix, $nextNumber, $config->number_format);
        });
    }

    private function formatNumber(string $prefix, int $number, string $numberFormat): string
    {
        $now = Carbon::now();
        $year = $now->year;
        $month = $now->month;
        if ($month >= 4) {
            $fy = substr((string) $year, -2) . '-' . substr((string) ($year + 1), -2);
        } else {
            $fy = substr((string) ($year - 1), -2) . '-' . substr((string) $year, -2);
        }

        $paddedNum = str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        return str_replace(
            ['{PREFIX}', '{FY}', '{NUM}'],
            [$prefix, $fy, $paddedNum],
            $numberFormat
        );
    }
}
