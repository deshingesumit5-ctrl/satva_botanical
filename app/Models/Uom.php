<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Uom extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'decimal_precision' => 'integer',
        'conversion_factor' => 'decimal:4',
        'is_stock_unit'     => 'boolean',
    ];

    public const UOM_TYPES = [
        'Weight',
        'Volume',
        'Quantity / Count',
        'Time',
        'Temperature',
        'Pressure',
        'Length',
        'Area',
        'Other',
    ];

    public const STOCK_UOM_TYPES = [
        'Weight',
        'Volume',
        'Quantity / Count',
        'Length',
        'Area',
        'Other',
    ];

    public const PROCESS_UOM_TYPES = [
        'Time',
        'Temperature',
        'Pressure',
    ];

    public const PRECISION_OPTIONS = [
        0 => '0 - No decimal places',
        1 => '1',
        2 => '2',
        3 => '3',
        4 => '4',
    ];

    public static function isStockType(string $uomType): bool
    {
        return in_array($uomType, self::STOCK_UOM_TYPES, true);
    }

    public static function normalizeUomType(?string $input): string
    {
        $val = trim((string) $input);
        if ($val === 'Count') {
            return 'Quantity / Count';
        }
        if ($val === 'Measurement') {
            return 'Other';
        }
        if (in_array($val, self::UOM_TYPES, true)) {
            return $val;
        }
        return $val !== '' ? $val : 'Other';
    }

    /**
     * Map new UOM Type back to the legacy ENUM column values on uoms.category
     * so any legacy query on category keeps working without errors.
     */
    public static function legacyCategoryForType(string $uomType): string
    {
        return match ($uomType) {
            'Weight'           => 'Weight',
            'Volume'           => 'Volume',
            'Quantity / Count' => 'Count',
            'Time'             => 'Time',
            default            => 'Measurement',
        };
    }

    public static function stepForPrecision(?int $precision): string
    {
        $p = max(0, min(4, (int) ($precision ?? 2)));
        if ($p === 0) {
            return '1';
        }
        return '0.' . str_repeat('0', $p - 1) . '1';
    }

    public function stepValue(): string
    {
        return self::stepForPrecision($this->decimal_precision);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'Active');
    }

    public function scopeStockUnits(Builder $query): Builder
    {
        return $query->where('is_stock_unit', true);
    }

    /**
     * Load dropdown UOM options (active only, optionally stock-only), plus an
     * inactive existing record if editing a historical item.
     */
    public static function dropdownOptions(bool $stockOnly = false, ?int $includeId = null)
    {
        return self::query()
            ->where(function (Builder $q) use ($stockOnly, $includeId) {
                $q->where(function (Builder $active) use ($stockOnly) {
                    $active->where('status', 'Active');
                    if ($stockOnly) {
                        $active->where('is_stock_unit', true);
                    }
                });
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderBy('uom_code')
            ->get();
    }

    public function getNameAttribute()
    {
        return $this->attributes['uom_name'] ?? $this->attributes['name'] ?? '';
    }

    public function getCodeAttribute()
    {
        return $this->attributes['uom_code'] ?? $this->attributes['code'] ?? '';
    }

    public function getSymbolAttribute()
    {
        return $this->attributes['uom_code'] ?? $this->attributes['symbol'] ?? '';
    }

    public function getDisplayLabelAttribute(): string
    {
        $code = trim((string) ($this->attributes['uom_code'] ?? ''));
        $name = trim((string) ($this->attributes['uom_name'] ?? ''));

        if ($code !== '' && $name !== '') {
            return "{$code} - {$name}";
        }

        return $code ?: $name;
    }

    public function getResolvedUomTypeAttribute(): string
    {
        if (!empty($this->attributes['uom_type'])) {
            return $this->attributes['uom_type'];
        }

        return self::normalizeUomType($this->attributes['category'] ?? 'Other');
    }

    public function setNameAttribute($value)
    {
        $this->attributes['uom_name'] = $value;
    }

    public function setCodeAttribute($value)
    {
        $this->attributes['uom_code'] = $value;
    }

    public function setSymbolAttribute($value)
    {
        $this->attributes['uom_code'] = $value;
    }

    public function getDecimalPlacesAttribute()
    {
        return $this->attributes['decimal_precision'] ?? 2;
    }

    public function setDecimalPlacesAttribute($value)
    {
        $this->attributes['decimal_precision'] = $value;
    }

    public function baseUom()
    {
        return $this->belongsTo(Uom::class, 'base_uom_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'base_uom_id');
    }

    public function materials()
    {
        return $this->hasMany(Material::class, 'base_uom_id');
    }
}
