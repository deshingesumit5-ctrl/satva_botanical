<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\StateMaster;
use App\Services\AuditService;
use App\Services\GstRegistrationManager;
use App\Support\MediaStorage;
use App\Services\GstinValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CompanySettingController extends Controller
{
    public function edit()
    {
        $company = CompanySetting::with(['stateMaster', 'gstRegistrations.state'])->firstOrCreate(['id' => 1]);
        $states = StateMaster::dropdownOptions($company->state_id, true);
        return view('settings.company', compact('company', 'states'));
    }

    public function update(Request $request)
    {
        $company = CompanySetting::firstOrCreate(['id' => 1]);

        if ($request->has('phone') && !$request->has('contact_number')) {
            $request->merge(['contact_number' => $request->input('phone')]);
        }

        if (!$request->filled('state_id') && $request->filled('state')) {
            $resolved = GstRegistrationManager::resolveStateId(null, $request->input('state'));
            if ($resolved) {
                $request->merge(['state_id' => $resolved]);
            }
        }

        $validator = Validator::make($request->all(), [
            'company_code' => 'nullable|string|max:30',
            'company_name' => 'required|string|max:150',
            'short_name' => 'nullable|string|max:60',
            'address' => 'nullable|string',
            'communication_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'state_id' => 'nullable|exists:state_master,id',
            'country' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'contact_person' => 'nullable|string|max:100',
            'contact_number' => 'nullable|digits:10',
            'phone' => 'nullable|digits:10',
            'email' => 'nullable|email|max:100',
            'gstin' => ['nullable', 'string', 'size:15', 'regex:' . GstinValidator::GSTIN_REGEX],
            'gst_registered' => 'nullable|boolean',
            'gst_registrations' => 'nullable|array',
            'gst_registrations.*.gstin' => 'nullable|string|max:15',
            'gst_registrations.*.state_id' => 'nullable|exists:state_master,id',
            'gst_registrations.*.registration_address' => 'nullable|string|max:500',
            'gst_registrations.*.effective_date' => 'nullable|date',
            'gst_registrations.*.status' => 'nullable|in:Active,Inactive',
            'gst_registrations.*.is_default' => 'nullable',
            'pan' => ['nullable', 'string', 'size:10', 'regex:/^[A-Za-z0-9]{10}$/'],
            'cin_no' => 'nullable|string|max:40',
            'drug_license_no' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:150',
            'default_currency' => 'nullable|string|max:10',
            'date_format' => 'nullable|string|max:20',
            'financial_year_start' => 'nullable|string|max:10',
            'logo' => 'nullable|image|max:2048',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($request->boolean('gst_registered') && $request->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $request->input('gst_registrations', []), 'gst_registrations');
            }
        });

        $validated = $validator->validate();

        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : (bool) $company->gst_registered;
        $legacyGstin = $validated['gstin'] ?? null;

        unset($validated['phone'], $validated['gst_registrations']);
        if (!empty($validated['pan'])) {
            $validated['pan'] = strtoupper($validated['pan']);
        }
        if (!empty($validated['state_id'])) {
            $stateRec = StateMaster::find($validated['state_id']);
            if ($stateRec) {
                $validated['state'] = $stateRec->state_name;
            }
        }
        $validated = array_filter($validated, fn($v, $k) => !in_array($k, ['default_currency', 'date_format', 'financial_year_start']) || $v !== null, ARRAY_FILTER_USE_BOTH);

        if ($request->hasFile('logo')) {
            $validated['logo'] = MediaStorage::store($request->file('logo'), 'company');
        }

        DB::transaction(function () use ($company, $validated, $regRows, $gstRegistered, $legacyGstin) {
            $old = $company->load('gstRegistrations')->toArray();
            $company->update($validated);
            GstRegistrationManager::sync(
                $company,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $company->state_id,
                $company->address
            );
            AuditService::log('settings', 'COMPANY', 'update_company_settings', $old, $company->fresh('gstRegistrations')->toArray(), 'Updated company profile');
        });

        return redirect()->back()->with('success', 'Company settings updated successfully.');
    }
}
