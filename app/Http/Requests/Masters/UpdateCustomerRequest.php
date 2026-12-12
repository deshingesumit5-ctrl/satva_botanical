<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $id = $this->route('customer');
        return [
            'code'            => "required|string|max:50|unique:customers,code,{$id}",
            'name'            => 'required|string|max:255',
            'contact_person'  => 'nullable|string|max:255',
            'email'           => 'nullable|email|max:255',
            'mobile'          => 'required|digits:10',
            'pan'             => ['nullable', 'string', 'size:10', 'regex:/^[A-Za-z0-9]{10}$/'],
            'address'         => 'nullable|string|max:500',
            'city'            => 'nullable|string|max:100',
            'state'           => 'nullable|string|max:100',
            'state_code'      => 'nullable|string|max:10',
            'country'         => 'nullable|string|max:100',
            'pincode'         => 'nullable|string|max:20',
            'gstin'           => 'nullable|string|max:20',
            'credit_limit'    => 'nullable|numeric|min:0',
            'opening_balance' => ['nullable', 'numeric', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'payment_terms'   => 'nullable|string|max:255',
            'is_active'       => 'boolean',
        ];
    }
}
