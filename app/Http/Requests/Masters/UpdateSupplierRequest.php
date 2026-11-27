<?php

namespace App\Http\Requests\Masters;

use App\Models\Material;
use App\Models\Product;
use App\Services\GstRegistrationManager;
use App\Services\GstinValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('address_line') && !$this->has('address')) {
            $this->merge(['address' => $this->input('address_line')]);
        }
        if ($this->has('payment_terms_days') && !$this->has('payment_terms')) {
            $this->merge(['payment_terms' => $this->input('payment_terms_days')]);
        }
        if (!$this->filled('address') && $this->filled('registered_address.address_line_1')) {
            $this->merge(['address' => $this->input('registered_address.address_line_1')]);
        }
        if (!$this->filled('state_id') && $this->filled('registered_address.state_id')) {
            $this->merge(['state_id' => $this->input('registered_address.state_id')]);
        }
        if (!$this->filled('city') && $this->filled('registered_address.city')) {
            $this->merge(['city' => $this->input('registered_address.city')]);
        }
        if (!$this->filled('pincode') && $this->filled('registered_address.pincode')) {
            $this->merge(['pincode' => $this->input('registered_address.pincode')]);
        }
        if (!$this->filled('landmark') && $this->filled('registered_address.landmark')) {
            $this->merge(['landmark' => $this->input('registered_address.landmark')]);
        }
        if (!$this->filled('state_id') && $this->filled('state')) {
            $resolved = GstRegistrationManager::resolveStateId(null, $this->input('state'));
            if ($resolved) {
                $this->merge(['state_id' => $resolved]);
            }
        }
        if ($this->filled('gstin')) {
            $this->merge(['gstin' => strtoupper(trim((string) $this->input('gstin')))]);
        }
        if ($this->filled('pan')) {
            $this->merge(['pan' => strtoupper(trim((string) $this->input('pan')))]);
        }
        if ($this->filled('ifsc_code')) {
            $this->merge(['ifsc_code' => strtoupper(trim((string) $this->input('ifsc_code')))]);
        }
        if ($this->has('opening_balance') && ($this->input('opening_balance') === '' || $this->input('opening_balance') === null)) {
            $this->merge(['opening_balance' => 0]);
        }
        if ($this->has('supplier_status') && !$this->has('status')) {
            $ss = $this->input('supplier_status');
            $this->merge(['status' => $ss === 'Active' ? 'Active' : 'Inactive']);
        }
    }

    public function rules(): array
    {
        $supplier = $this->route('supplier');
        $supplierId = is_object($supplier) ? $supplier->id : $supplier;
        $isFullForm = $this->boolean('has_supplier_form');

        return [
            'name'             => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->whereNull('deleted_at')->ignore($supplierId)],
            'display_name'     => 'nullable|string|max:150',
            'supplier_type'    => 'nullable|string|max:60',
            'business_type'    => 'nullable|string|max:80',
            'contact_person'   => ($isFullForm ? 'required' : 'sometimes|required') . '|string|max:100',
            'designation'      => 'nullable|string|max:100',
            'mobile'           => ($isFullForm ? 'required' : 'sometimes|required') . '|digits:10',
            'alternate_mobile' => 'nullable|digits:10',
            'email'            => 'nullable|email|max:100',
            'alternate_email'  => 'nullable|email|max:120',
            'website'          => 'nullable|url|max:255',
            'state_id'         => ($isFullForm ? 'required_without:state|nullable' : 'nullable') . '|exists:state_master,id',
            'state'            => 'nullable|string|max:100',
            'address'          => ($isFullForm ? 'required' : 'sometimes|required') . '|string',
            'landmark'         => 'nullable|string',
            'products'         => [$isFullForm ? 'required' : 'sometimes', 'array', 'min:1'],
            'products.*'       => [
                'string',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (!preg_match('/^(material|product):(\d+)$/', (string) $value, $m)) {
                        $fail('Invalid product or material selection.');
                        return;
                    }
                    $exists = $m[1] === 'material'
                        ? Material::where('id', (int) $m[2])->exists()
                        : Product::where('id', (int) $m[2])->exists();
                    if (!$exists) {
                        $fail('Selected product or material does not exist.');
                    }
                },
            ],
            'gst_registered'                             => 'nullable|boolean',
            'gst_registrations'                          => 'nullable|array',
            'gst_registrations.*.id'                     => 'nullable|integer',
            'gst_registrations.*.gstin'                  => 'nullable|string|max:15',
            'gst_registrations.*.registration_type'      => 'nullable|string|max:40',
            'gst_registrations.*.state_id'               => 'nullable|exists:state_master,id',
            'gst_registrations.*.registration_address'   => 'nullable|string|max:500',
            'gst_registrations.*.gst_pincode'            => 'nullable|string|max:20',
            'gst_registrations.*.effective_date'         => 'nullable|date',
            'gst_registrations.*.effective_from'         => 'nullable|date',
            'gst_registrations.*.effective_to'           => 'nullable|date',
            'gst_registrations.*.status'                 => 'nullable|in:Active,Inactive',
            'gst_registrations.*.gst_status'             => 'nullable|in:Active,Inactive,Expired,Cancelled,Suspended',
            'gst_registrations.*.verification_status'    => 'nullable|in:Pending,Verified,Not Verified,Failed',
            'gst_registrations.*.remarks'                => 'nullable|string|max:255',
            'gst_registrations.*.is_default'             => 'nullable',
            'gstin'           => [
                'nullable',
                'string',
                'size:15',
                'regex:' . GstinValidator::GSTIN_REGEX,
                Rule::unique('suppliers', 'gstin')->whereNull('deleted_at')->ignore($supplierId),
            ],
            'status'          => 'required|in:Active,Inactive',
            'supplier_status' => 'nullable|in:Draft,Pending Approval,Active,Inactive,Blocked',
            'pan'             => ['nullable', 'string', 'size:10', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/'],
            'opening_balance' => ['nullable', 'numeric', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'remarks'         => 'nullable|string',
            'bank_name'       => 'nullable|string|max:120',
            'account_no'      => ['nullable', 'regex:/^[0-9]{9,18}$/'],
            'ifsc_code'       => ['nullable', 'string', 'size:11', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'micr_code'       => ['nullable', 'digits:9'],
            'branch_name'     => 'nullable|string|max:120',
            'branch_city'     => 'nullable|string|max:100',
            'account_type'    => 'nullable|in:Savings,Current,Cash Credit,Overdraft,Other',
            'payment_terms'   => 'nullable|string|max:100',
            'city'            => 'nullable|string|max:100',
            'pincode'         => 'nullable|string|max:20',
            'bank_details'    => 'nullable|string',
            'registered_address'    => 'nullable|array',
            'communication_address' => 'nullable|array',
            'additional_addresses'  => 'nullable|array',
            'bank_accounts'         => 'nullable|array',
            'commercial_terms'      => 'nullable|array',
            'commercial_terms.credit_period_days'      => 'nullable|integer|min:0',
            'commercial_terms.credit_limit'            => 'nullable|numeric|min:0',
            'commercial_terms.advance_percentage'      => 'nullable|numeric|min:0|max:100',
            'commercial_terms.standard_lead_time_days' => 'nullable|integer|min:0',
            'commercial_terms.minimum_order_value'     => 'nullable|numeric|min:0',
        ];
    }

    public function withValidator($validator): void
    {
        $supplier = $this->route('supplier');
        $supplierId = is_object($supplier) ? $supplier->id : (int) $supplier;

        $validator->after(function ($v) use ($supplierId) {
            if ($this->boolean('gst_registered') && $this->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $this->input('gst_registrations', []), 'gst_registrations', 'supplier', $supplierId);
            }

            foreach ((array) $this->input('bank_accounts', []) as $idx => $bank) {
                if (!is_array($bank)) {
                    continue;
                }
                $acct = trim((string) ($bank['account_number'] ?? ''));
                $confirm = trim((string) ($bank['confirm_account_number'] ?? ''));
                $ifsc = strtoupper(trim((string) ($bank['ifsc_code'] ?? '')));
                $bankName = trim((string) ($bank['bank_name'] ?? ''));
                $existingId = !empty($bank['id']);

                if ($acct === '' && $bankName === '' && $ifsc === '') {
                    continue;
                }
                if ($acct !== '') {
                    if (!preg_match('/^[0-9]{9,18}$/', $acct)) {
                        $v->errors()->add("bank_accounts.{$idx}.account_number", 'Account Number must be 9 to 18 digits.');
                    }
                    if ($confirm !== '' && $confirm !== $acct) {
                        $v->errors()->add("bank_accounts.{$idx}.confirm_account_number", 'Account Number and Confirm Account Number must match.');
                    }
                } elseif (!$existingId) {
                    $v->errors()->add("bank_accounts.{$idx}.account_number", 'Account Number is required for new bank accounts.');
                }
                if ($ifsc !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                    $v->errors()->add("bank_accounts.{$idx}.ifsc_code", 'IFSC Code must follow standard 11-character format (e.g. HDFC0001234).');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'gstin.regex'           => 'GSTIN must be a valid 15-character GSTIN (e.g. 27ABCDE1234F1Z5).',
            'pan.regex'             => 'PAN No must be a valid 10-character PAN (e.g. ABCDE1234F).',
            'ifsc_code.regex'       => 'IFSC Code must be 4 letters, followed by 0, followed by 6 alphanumerics (e.g. HDFC0001234).',
            'account_no.regex'      => 'Account No must be 9 to 18 digits.',
            'micr_code.digits'      => 'MICR Code must be exactly 9 digits.',
            'opening_balance.regex' => 'Opening Balance must be numeric with up to 2 decimal places.',
        ];
    }
}
