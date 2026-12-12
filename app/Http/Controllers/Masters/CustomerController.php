<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\StateMaster;
use App\Services\AuditService;
use App\Services\GstRegistrationManager;
use App\Services\GstinValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Customer::with(['stateMaster', 'defaultGstRegistration']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                  ->orWhereLike('code', "%{$search}%")
                  ->orWhereLike('contact_person', "%{$search}%")
                  ->orWhereLike('email', "%{$search}%")
                  ->orWhereLike('mobile', "%{$search}%")
                  ->orWhereLike('city', "%{$search}%")
                  ->orWhereLike('state', "%{$search}%")
                  ->orWhereLike('pan', "%{$search}%")
                  ->orWhereLike('gstin', "%{$search}%")
                  ->orWhereHas('stateMaster', fn ($sq) => $sq->whereLike('state_name', "%{$search}%")->orWhereLike('gst_state_code', "%{$search}%"))
                  ->orWhereHas('gstRegistrations', fn ($gq) => $gq->whereLike('gstin', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $customers = $query->latest()->paginate($perPage)->withQueryString();

        return view('masters.customers.index', compact('customers'));
    }

    public function create()
    {
        $states = StateMaster::dropdownOptions(null, true);
        $nextCode = $this->generateNextCustomerCode();
        return view('masters.customers.create', compact('states', 'nextCode'));
    }

    public function store(Request $request)
    {
        if ($request->has('customer_code') && !$request->has('code')) {
            $request->merge(['code' => $request->input('customer_code')]);
        }
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code'))) ?: null]);
        }
        if (!$request->filled('state_id') && $request->filled('state')) {
            $resolved = GstRegistrationManager::resolveStateId(null, $request->input('state'));
            if ($resolved) {
                $request->merge(['state_id' => $resolved]);
            }
        }
        if ($request->filled('gstin')) {
            $request->merge(['gstin' => strtoupper(trim((string) $request->input('gstin')))]);
        }
        if (!$request->has('opening_balance') || $request->input('opening_balance') === '' || $request->input('opening_balance') === null) {
            $request->merge(['opening_balance' => 0]);
        }

        $validator = Validator::make($request->all(), [
            'code' => 'nullable|string|max:30|unique:customers,code',
            'name' => 'required|string|max:150',
            'contact_person' => 'nullable|string|max:100',
            'mobile' => 'required|digits:10',
            'email' => 'nullable|email|max:100',
            'billing_address' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'state_id' => 'nullable|exists:state_master,id',
            'state_code' => 'nullable|string|max:10',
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
            'payment_terms' => 'nullable|string|max:100',
            'payment_terms_days' => 'nullable|integer|min:0',
            'credit_limit' => 'nullable|numeric|min:0',
            'opening_balance' => ['nullable', 'numeric', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'status' => 'required|in:Active,Inactive',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($request->boolean('gst_registered') && $request->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $request->input('gst_registrations', []), 'gst_registrations');
            }
        });

        $validated = $validator->validate();

        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : !empty($validated['gstin']);
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['gst_registrations']);

        $validated = $this->normalizeCustomerAttributes($validated, true, true);

        $customer = DB::transaction(function () use ($validated, $regRows, $gstRegistered, $legacyGstin) {
            if (empty($validated['code'])) {
                $validated['code'] = $this->generateNextCustomerCode();
            }
            $customer = Customer::create($validated);
            GstRegistrationManager::sync(
                $customer,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $customer->state_id,
                $customer->billing_address
            );
            AuditService::log('masters', $customer->code, 'create', null, $customer->load('gstRegistrations')->toArray(), 'Created customer');
            return $customer;
        });

        return redirect()->route('masters.customers.index')->with('success', "Customer '{$customer->name}' created successfully.");
    }

    public function show(Customer $customer)
    {
        $customer->load(['stateMaster', 'gstRegistrations.state', 'salesOrders']);
        return view('masters.customers.show', compact('customer'));
    }

    public function edit(Customer $customer)
    {
        $customer->load(['stateMaster', 'gstRegistrations.state']);
        $states = StateMaster::dropdownOptions($customer->state_id, true);
        return view('masters.customers.edit', compact('customer', 'states'));
    }

    public function update(Request $request, Customer $customer)
    {
        if (!$request->filled('state_id') && $request->filled('state')) {
            $resolved = GstRegistrationManager::resolveStateId(null, $request->input('state'));
            if ($resolved) {
                $request->merge(['state_id' => $resolved]);
            }
        }
        if ($request->filled('gstin')) {
            $request->merge(['gstin' => strtoupper(trim((string) $request->input('gstin')))]);
        }
        if ($request->has('opening_balance') && ($request->input('opening_balance') === '' || $request->input('opening_balance') === null)) {
            $request->merge(['opening_balance' => 0]);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:150',
            'contact_person' => 'nullable|string|max:100',
            'mobile' => 'required|digits:10',
            'email' => 'nullable|email|max:100',
            'billing_address' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'state_id' => 'nullable|exists:state_master,id',
            'state_code' => 'nullable|string|max:10',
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
            'payment_terms' => 'nullable|string|max:100',
            'payment_terms_days' => 'nullable|integer|min:0',
            'credit_limit' => 'nullable|numeric|min:0',
            'opening_balance' => ['nullable', 'numeric', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'status' => 'required|in:Active,Inactive',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($request->boolean('gst_registered') && $request->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $request->input('gst_registrations', []), 'gst_registrations');
            }
        });

        $validated = $validator->validate();

        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : (bool) $customer->gst_registered;
        $legacyGstin = $validated['gstin'] ?? null;
        unset($validated['gst_registrations']);

        $validated = $this->normalizeCustomerAttributes($validated, $gstRegistered);

        DB::transaction(function () use ($customer, $validated, $regRows, $gstRegistered, $legacyGstin) {
            $old = $customer->load('gstRegistrations')->toArray();
            $customer->update($validated);
            GstRegistrationManager::sync(
                $customer,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $customer->state_id,
                $customer->billing_address
            );
            AuditService::log('masters', $customer->code, 'update', $old, $customer->fresh('gstRegistrations')->toArray(), 'Updated customer');
        });

        return redirect()->route('masters.customers.index')->with('success', "Customer '{$customer->name}' updated successfully.");
    }

    public function destroy(Customer $customer)
    {
        if ($customer->salesOrders()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $customer->toArray();
            $customer->delete();
            AuditService::log('masters', $customer->code, 'delete', $old, null, 'Deleted customer');

            return redirect()->route('masters.customers.index')->with('success', "Customer deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Customer $customer)
    {
        $old = $customer->status;
        $customer->status = ($customer->status === 'Active') ? 'Inactive' : 'Active';
        $customer->save();

        AuditService::log('masters', $customer->code, 'status_change', ['status' => $old], ['status' => $customer->status], 'Toggled customer status');

        return redirect()->back()->with('success', "Customer '{$customer->name}' status updated to {$customer->status}.");
    }

    /**
     * Normalize derived Customer attributes shared across create and update.
     */
    private function normalizeCustomerAttributes(array $validated, bool $gstRegistered, bool $isCreate = false): array
    {
        if (!empty($validated['state_id'])) {
            $stateMaster = StateMaster::find($validated['state_id']);
            if ($stateMaster) {
                if (empty($validated['state'])) {
                    $validated['state'] = $stateMaster->state_name;
                }
                $validated['state_code'] = $stateMaster->gst_state_code;
            }
        } elseif (array_key_exists('state_id', $validated)) {
            $validated['state_code'] = null;
        }

        if ($isCreate || array_key_exists('opening_balance', $validated)) {
            $validated['opening_balance'] = isset($validated['opening_balance']) && $validated['opening_balance'] !== ''
                ? round((float) $validated['opening_balance'], 2)
                : 0.00;
        }

        $validated['gst_registered'] = $gstRegistered;
        if (!empty($validated['pan'])) {
            $validated['pan'] = strtoupper($validated['pan']);
        }
        if (array_key_exists('payment_terms_days', $validated) && $validated['payment_terms_days'] !== null && $validated['payment_terms_days'] !== '') {
            $validated['payment_terms_days'] = (int) $validated['payment_terms_days'];
            if (empty($validated['payment_terms'])) {
                $validated['payment_terms'] = $validated['payment_terms_days'] . ' Days';
            }
        }

        return $validated;
    }

    protected function generateNextCustomerCode(): string
    {
        $existingCodes = Customer::withTrashed()
            ->pluck('code')
            ->map(fn ($code) => strtoupper((string) $code))
            ->flip()
            ->all();

        $number = 1;
        do {
            $candidate = 'CUST-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            $number++;
        } while (isset($existingCodes[$candidate]));

        return $candidate;
    }
}
