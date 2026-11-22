<?php

namespace App\Http\Requests\Masters;

use App\Models\Material;
use App\Models\Product;
use App\Services\GstRegistrationManager;
use App\Services\GstinValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('supplier_code') && !$this->has('code')) {
            $this->merge(['code' => $this->input('supplier_code')]);
        }
        if ($this->has('address_line') && !$this->has('address')) {
            $this->merge(['address' => $this->input('address_line')]);
        }
        if ($this->has('payment_terms_days') && !$this->has('payment_terms')) {
            $this->merge(['payment_terms' => $this->input('payment_terms_days')]);
        }
        if ($this->has('code')) {
            $this->merge(['code' => trim((string) $this->input('code')) ?: null]);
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
        if (!$this->has('opening_balance') || $this->input('opening_balance') === '' || $this->input('opening_balance') === null) {
            $this->merge(['opening_balance' => 0]);
        }
        if (!$this->has('status')) {
            $this->merge(['status' => 'Active']);
        }
    }

    public function rules(): array
    {
        return [
            'code'            => ['nullable', 'string', 'max:30', Rule::unique('suppliers', 'code')->whereNull('deleted_at')],
            'name'            => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->whereNull('deleted_at')],
            'contact_person'  => 'required|string|max:100',
            'mobile'          => 'required|digits:10',
            'state_id'        => 'required_without:state|nullable|exists:state_master,id',
            'state'           => 'nullable|string|max:100',
            'address'         => 'required|string',
            'landmark'        => 'nullable|string',
            'products'        => ['required', 'array', 'min:1'],
            'products.*'      => [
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
            'gst_registered'  => 'nullable|boolean',
            'gst_registrations' => 'nullable|array',
            'gst_registrations.*.gstin' => 'nullable|string|max:15',
            'gst_registrations.*.state_id' => 'nullable|exists:state_master,id',
            'gst_registrations.*.registration_address' => 'nullable|string|max:500',
            'gst_registrations.*.effective_date' => 'nullable|date',
            'gst_registrations.*.status' => 'nullable|in:Active,Inactive',
            'gst_registrations.*.is_default' => 'nullable',
            'gstin'           => [
                'nullable',
                'string',
                'size:15',
                'regex:' . GstinValidator::GSTIN_REGEX,
                Rule::unique('suppliers', 'gstin')->whereNull('deleted_at'),
            ],
            'status'          => 'required|in:Active,Inactive',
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
            'email'           => 'nullable|email|max:100',
            'payment_terms'   => 'nullable|string|max:100',
            'city'            => 'nullable|string|max:100',
            'pincode'         => 'nullable|string|max:20',
            'bank_details'    => 'nullable|string',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->boolean('gst_registered') && $this->has('gst_registrations')) {
                GstinValidator::validateRegistrationRows($v, (array) $this->input('gst_registrations', []), 'gst_registrations');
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
