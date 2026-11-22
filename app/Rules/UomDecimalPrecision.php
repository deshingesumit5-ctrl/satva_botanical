<?php

namespace App\Rules;

use App\Models\Uom;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UomDecimalPrecision implements ValidationRule
{
    protected ?Uom $uom;
    protected string $label;

    public function __construct(Uom|int|string|null $uom, string $label = 'Quantity')
    {
        if ($uom instanceof Uom) {
            $this->uom = $uom;
        } elseif ($uom !== null && $uom !== '') {
            $this->uom = Uom::find($uom);
        } else {
            $this->uom = null;
        }

        $this->label = $label;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        self::check($value, $this->uom, $fail, $this->label);
    }

    /**
     * Reusable validation helper for both single-field rules and controller after()-hooks.
     */
    public static function check(mixed $value, Uom|int|string|null $uom, callable $fail, string $label = 'Quantity'): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!$uom instanceof Uom) {
            $uom = ($uom !== null && $uom !== '') ? Uom::find($uom) : null;
        }

        if (!$uom) {
            return true;
        }

        $precision = max(0, min(4, (int) ($uom->decimal_precision ?? 2)));
        $code = $uom->uom_code ?: $uom->uom_name ?: 'this UOM';

        $str = trim((string) $value);
        if (!preg_match('/^-?\d+(?:\.(\d+))?$/', $str, $matches)) {
            $fail("{$label} must be a valid number.");
            return false;
        }

        $fraction = rtrim($matches[1] ?? '', '0');
        if (strlen($fraction) > $precision) {
            $fail("{$label} in {$code} allows up to {$precision} decimal places.");
            return false;
        }

        return true;
    }

    /**
     * Validate array line items inside a controller validator after()-hook.
     */
    public static function validateLines($validator, array $items, string $itemsKey = 'items', string $qtyKey = 'quantity', string $uomKey = 'uom_id', string $label = 'Quantity'): void
    {
        $uomIds = collect($items)->pluck($uomKey)->filter()->unique()->values();
        if ($uomIds->isEmpty()) {
            return;
        }

        $uoms = Uom::whereIn('id', $uomIds)->get()->keyBy('id');

        foreach ($items as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $val = $row[$qtyKey] ?? null;
            $uomId = $row[$uomKey] ?? null;
            if ($val === null || $val === '' || !$uomId) {
                continue;
            }
            $uom = $uoms->get($uomId);
            if ($uom) {
                self::check($val, $uom, function ($msg) use ($validator, $itemsKey, $idx, $qtyKey) {
                    $validator->errors()->add("{$itemsKey}.{$idx}.{$qtyKey}", $msg);
                }, $label);
            }
        }
    }
}
