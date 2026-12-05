<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CodeGenerator
{
    /**
     * Generate the next unique sequential code for a master model (e.g. PLT-01, ACT-01).
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function next(string $modelClass, string $column, string $prefix, int $pad = 2): string
    {
        $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
        $query = $usesSoftDeletes ? $modelClass::withTrashed() : $modelClass::query();

        $existingCodes = $query->pluck($column)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->flip()
            ->all();

        $number = 1;
        do {
            $candidate = $prefix . str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
            $number++;
        } while (isset($existingCodes[$candidate]));

        return $candidate;
    }
}
