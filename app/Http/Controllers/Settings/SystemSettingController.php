<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SystemSettingController extends Controller
{
    public function edit()
    {
        $system = SystemSetting::firstOrCreate(['id' => 1]);
        return view('settings.system', compact('system'));
    }

    public function update(Request $request)
    {
        $system = SystemSetting::firstOrCreate(['id' => 1]);

        if ($request->has('timezone') && !$request->has('default_timezone')) {
            $request->merge(['default_timezone' => $request->input('timezone')]);
        }
        if ($request->has('currency') && !$request->has('default_currency')) {
            $request->merge(['default_currency' => $request->input('currency')]);
        }
        if ($request->has('date_format') && !$request->has('default_date_format')) {
            $request->merge(['default_date_format' => $request->input('date_format')]);
        }
        if ($request->has('valuation_method') && !$request->has('inventory_valuation_method')) {
            $request->merge(['inventory_valuation_method' => $request->input('valuation_method')]);
        }

        $validated = $request->validate([
            'application_name'                       => 'nullable|string|max:100',
            'default_timezone'                       => 'required|string|max:50',
            'default_currency'                       => 'required|string|max:10',
            'default_date_format'                    => 'required|string|max:20',
            'decimal_precision'                      => 'nullable|integer|min:0|max:4',
            'quantity_precision'                     => 'nullable|integer|min:0|max:4',
            'default_language'                       => 'nullable|string|max:10',
            'email_notifications'                    => 'boolean',
            'attachment_size_limit_mb'               => 'nullable|integer|min:1|max:50',
            'session_timeout_minutes'                => 'required|integer|min:15|max:1440',
            'inventory_valuation_method'             => 'required|in:Weighted Average,FIFO',
            'allow_multi_role_assignment'            => 'nullable|boolean',
            'enable_role_permission_maker_checker'   => 'nullable|boolean',
            'auto_deactivate_user_on_employee_exit'  => 'nullable|boolean',
            'enable_supplier_approval_workflow'      => 'nullable|boolean',
            'enable_supplier_maker_checker'          => 'nullable|boolean',
            'supplier_credit_limit_action'           => 'nullable|in:Warn,Block,Ignore',
            'allow_manual_supplier_code'             => 'nullable|boolean',
            'supplier_types_text'                    => 'nullable|string',
            'supplier_business_types_text'           => 'nullable|string',
            'supplier_payment_terms_text'            => 'nullable|string',
        ]);

        $validated['application_name'] = $validated['application_name'] ?? $system->application_name ?? 'Sattva Botanical';
        $validated['email_notifications'] = $request->boolean('email_notifications');

        if ($request->has('has_governance_settings')) {
            $validated['allow_multi_role_assignment'] = $request->boolean('allow_multi_role_assignment');
            $validated['enable_role_permission_maker_checker'] = $request->boolean('enable_role_permission_maker_checker');
            $validated['auto_deactivate_user_on_employee_exit'] = $request->boolean('auto_deactivate_user_on_employee_exit');
            $validated['enable_supplier_approval_workflow'] = $request->boolean('enable_supplier_approval_workflow');
            $validated['enable_supplier_maker_checker'] = $request->boolean('enable_supplier_maker_checker');
            $validated['allow_manual_supplier_code'] = $request->boolean('allow_manual_supplier_code');
        }

        foreach ([
            'supplier_types_text'          => 'supplier_types',
            'supplier_business_types_text' => 'supplier_business_types',
            'supplier_payment_terms_text'  => 'supplier_payment_terms_options',
        ] as $inputKey => $colKey) {
            if ($request->has($inputKey)) {
                $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $request->input($inputKey)))));
                $validated[$colKey] = !empty($lines) ? $lines : null;
            }
            unset($validated[$inputKey]);
        }

        $old = $system->toArray();
        $system->update($validated);
        Cache::flush();

        AuditService::log('settings', 'SYSTEM', 'update_system_settings', $old, $system->toArray(), 'Updated system parameters');

        return redirect()->back()->with('success', 'System settings saved successfully.');
    }
}
