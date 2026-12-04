<?php

namespace App\Http\Controllers\Masters;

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
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $query = CompanySetting::with(['stateMaster', 'defaultGstRegistration'])
            ->withCount(['plants', 'warehouses', 'gstRegistrations']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('company_name', "%{$search}%")
                    ->orWhereLike('company_code', "%{$search}%")
                    ->orWhereLike('short_name', "%{$search}%")
                    ->orWhereLike('gstin', "%{$search}%")
                    ->orWhereLike('pan', "%{$search}%")
                    ->orWhereLike('city', "%{$search}%")
                    ->orWhereLike('state', "%{$search}%")
                    ->orWhereHas('stateMaster', fn ($sq) => $sq->whereLike('state_name', "%{$search}%")->orWhereLike('gst_state_code', "%{$search}%"))
                    ->orWhereHas('gstRegistrations', fn ($gq) => $gq->whereLike('gstin', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $companies = $query->orderBy('id')->paginate(10)->withQueryString();

        return view('masters.companies.index', compact('companies'));
    }

    public function create()
    {
        $company = new CompanySetting([
            'company_code'         => CompanySetting::generateNextCode(),
            'country'              => 'India',
            'default_currency'     => 'INR',
            'date_format'          => 'd-m-Y',
            'financial_year_start' => '04-01',
            'status'               => 'Active',
        ]);
        $states = StateMaster::dropdownOptions(null, true);

        return view('masters.companies.create', compact('company', 'states'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateCompany($request);
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->boolean('gst_registered');
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['gst_registrations'], $validated['phone']);

        if ($request->hasFile('logo')) {
            $validated['logo'] = MediaStorage::store($request->file('logo'), 'company');
        }

        $company = DB::transaction(function () use ($validated, $regRows, $gstRegistered, $legacyGstin) {
            $comp = CompanySetting::create($validated);
            GstRegistrationManager::sync(
                $comp,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $comp->state_id,
                $comp->address
            );
            AuditService::log('masters', $comp->company_code ?? 'COMP', 'create', null, $comp->toArray(), 'Created company master');
            return $comp;
        });

        return redirect()->route('masters.companies.index')->with('success', "Company '{$company->company_name}' created successfully.");
    }

    public function show(CompanySetting $company)
    {
        $company->load(['stateMaster', 'gstRegistrations.state', 'plants', 'warehouses']);
        return view('masters.companies.show', compact('company'));
    }

    public function edit(CompanySetting $company)
    {
        $company->load(['stateMaster', 'gstRegistrations.state']);
        $states = StateMaster::dropdownOptions($company->state_id, true);
        return view('masters.companies.edit', compact('company', 'states'));
    }

    public function update(Request $request, CompanySetting $company)
    {
        $validated = $this->validateCompany($request, $company);
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : (bool) $company->gst_registered;
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['gst_registrations'], $validated['phone']);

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
            AuditService::log('masters', $company->company_code ?? 'COMP', 'update', $old, $company->fresh('gstRegistrations')->toArray(), 'Updated company master');
        });

        return redirect()->route('masters.companies.index')->with('success', "Company '{$company->company_name}' updated successfully.");
    }

    public function destroy(CompanySetting $company)
    {
        if ($company->id === 1) {
            if (request()->wantsJson()) {
                return response()->json(['message' => 'Primary organization Company #1 cannot be deleted.'], 422);
            }
            return redirect()->back()->with('error', 'Primary organization Company #1 cannot be deleted.');
        }

        if ($company->plants()->exists() || $company->warehouses()->exists()) {
            $msg = 'This company is linked to plants or warehouses and cannot be deleted. You can deactivate it.';
            if (request()->wantsJson()) {
                return response()->json(['message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        try {
            $old = $company->load('gstRegistrations')->toArray();
            $code = $company->company_code ?? 'COMP-' . $company->id;
            $name = $company->company_name;

            DB::transaction(function () use ($company, $old, $code) {
                $company->delete();
                AuditService::log('masters', $code, 'delete', $old, null, 'Deleted company');
            });

            if (request()->wantsJson()) {
                return response()->json(['message' => "Company '{$name}' deleted successfully."]);
            }

            return redirect()->route('masters.companies.index')->with('success', "Company '{$name}' deleted successfully.");
        } catch (\Throwable $e) {
            if (request()->wantsJson()) {
                return response()->json(['message' => 'Unable to delete this company because it is referenced by other records.'], 422);
            }
            return redirect()->back()->with('error', 'Unable to delete this company because it is referenced by other records.');
        }
    }

    public function toggleStatus(CompanySetting $company)
    {
        if ($company->id === 1 && $company->status === 'Active') {
            return redirect()->back()->with('error', 'Primary organization Company #1 cannot be deactivated.');
        }

        $old = $company->status;
        $company->status = ($old === 'Active') ? 'Inactive' : 'Active';
        $company->save();

        AuditService::log('masters', $company->company_code ?? 'COMP', 'status_change', ['status' => $old], ['status' => $company->status], 'Toggled company status');

        return redirect()->back()->with('success', "Company '{$company->company_name}' status updated to {$company->status}.");
    }

    private function validateCompany(Request $request, ?CompanySetting $existing = null): array
    {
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
            'company_code'          => ['required', 'string', 'max:30', Rule::unique('company_settings', 'company_code')->ignore($existing?->id)],
            'company_name'          => 'required|string|max:150',
            'short_name'            => 'nullable|string|max:60',
            'address'               => 'nullable|string',
            'communication_address' => 'nullable|string',
            'city'                  => 'nullable|string|max:100',
            'state'                 => 'nullable|string|max:100',
            'state_id'              => 'nullable|exists:state_master,id',
            'country'               => 'nullable|string|max:100',
            'pincode'               => 'nullable|string|max:20',
            'contact_person'        => 'nullable|string|max:100',
            'contact_number'        => 'nullable|string|max:20',
            'email'                 => 'nullable|email|max:100',
            'gstin'                 => ['nullable', 'string', 'size:15', 'regex:' . GstinValidator::GSTIN_REGEX],
            'gst_registered'        => 'nullable|boolean',
            'gst_registrations'     => 'nullable|array',
            'gst_registrations.*.gstin' => 'nullable|string|max:15',
            'gst_registrations.*.state_id' => 'nullable|exists:state_master,id',
            'gst_registrations.*.registration_address' => 'nullable|string|max:500',
            'gst_registrations.*.effective_date' => 'nullable|date',
            'gst_registrations.*.status' => 'nullable|in:Active,Inactive',
            'gst_registrations.*.is_default' => 'nullable',
            'pan'                   => ['nullable', 'string', 'size:10', 'regex:/^[A-Za-z0-9]{10}$/'],
            'cin_no'                => 'nullable|string|max:40',
            'drug_license_no'       => 'nullable|string|max:100',
            'website'               => 'nullable|string|max:150',
            'default_currency'      => 'nullable|string|max:10',
            'date_format'           => 'nullable|string|max:20',
            'financial_year_start'  => 'nullable|string|max:10',
            'status'                => 'nullable|in:Active,Inactive',
            'logo'                  => 'nullable|image|max:2048',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($request->boolean('gst_registered') && $request->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $request->input('gst_registrations', []), 'gst_registrations');
            }
        });

        $validated = $validator->validate();
        $validated['company_code'] = strtoupper(trim($validated['company_code']));
        if (!empty($validated['pan'])) {
            $validated['pan'] = strtoupper($validated['pan']);
        }
        if (!empty($validated['state_id'])) {
            $stateRec = StateMaster::find($validated['state_id']);
            if ($stateRec) {
                $validated['state'] = $stateRec->state_name;
            }
        }
        $validated['country'] = $validated['country'] ?? 'India';
        $validated['status'] = $validated['status'] ?? ($existing?->status ?: 'Active');

        return $validated;
    }
}
