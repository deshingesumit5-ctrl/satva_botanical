<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'email_notifications'                   => 'boolean',
        'allow_multi_role_assignment'           => 'boolean',
        'enable_role_permission_maker_checker'  => 'boolean',
        'auto_deactivate_user_on_employee_exit' => 'boolean',
        'enable_supplier_approval_workflow'     => 'boolean',
        'enable_supplier_maker_checker'         => 'boolean',
        'allow_manual_supplier_code'            => 'boolean',
        'supplier_types'                        => 'array',
        'supplier_business_types'               => 'array',
        'supplier_payment_terms_options'        => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::clearRequestCache());
        static::deleted(fn () => static::clearRequestCache());
    }

    public static function clearRequestCache(): void
    {
        if (app()->bound('request')) {
            request()->attributes->remove('_memo_system_setting_first');
        }
    }

    public static function getVal($key, $default = null)
    {
        $setting = null;
        if (app()->bound('request')) {
            $attrs = request()->attributes;
            if ($attrs->has('_memo_system_setting_first')) {
                $setting = $attrs->get('_memo_system_setting_first');
            } else {
                $setting = static::first();
                $attrs->set('_memo_system_setting_first', $setting);
            }
        } else {
            $setting = static::first();
        }

        if ($setting && isset($setting->{$key})) {
            return $setting->{$key};
        }
        return $default;
    }

    public static function supplierTypes(): array
    {
        $configured = static::getVal('supplier_types');
        if (is_array($configured) && count($configured) > 0) {
            return $configured;
        }
        return [
            'Manufacturer',
            'Distributor',
            'Wholesaler',
            'Retailer',
            'Trader',
            'Importer',
            'Service Provider',
            'Contractor',
            'Other',
        ];
    }

    public static function businessTypes(): array
    {
        $configured = static::getVal('supplier_business_types');
        if (is_array($configured) && count($configured) > 0) {
            return $configured;
        }
        return [
            'Individual',
            'Proprietorship',
            'Partnership',
            'Limited Liability Partnership (LLP)',
            'Private Limited Company',
            'Public Limited Company',
            'HUF',
            'Trust / Society',
            'Government Organization',
            'Other',
        ];
    }

    public static function paymentTermsOptions(): array
    {
        $configured = static::getVal('supplier_payment_terms_options');
        if (is_array($configured) && count($configured) > 0) {
            return $configured;
        }
        return [
            'Advance Payment',
            'Immediate Payment',
            '7 Days Credit',
            '15 Days Credit',
            '30 Days Credit',
            '45 Days Credit',
            '60 Days Credit',
            'Milestone',
            'Custom Terms',
        ];
    }
}
