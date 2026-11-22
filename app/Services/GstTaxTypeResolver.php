<?php

namespace App\Services;

use App\Models\CompanyGstRegistration;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerGstRegistration;
use App\Models\StateMaster;
use App\Models\Supplier;
use App\Models\SupplierGstRegistration;

class GstTaxTypeResolver
{
    public const SUPPLY_DOMESTIC_TAXABLE = 'DOMESTIC_TAXABLE';

    /**
     * Determine GST tax split (CGST+SGST vs IGST) for a Purchase document.
     * Address state is never consulted; only Company GST Registration and
     * Supplier GST Registration states determine tax type.
     *
     * @throws \InvalidArgumentException When required active registrations or states are missing
     */
    public function resolveForPurchase(
        ?int $companyRegistrationId,
        Supplier $supplier,
        ?int $supplierRegistrationId,
        float $taxableValue,
        float $totalTaxAmount,
        array $lineRates = [],
        string $supplyCategory = self::SUPPLY_DOMESTIC_TAXABLE
    ): array {
        // Extension point for future SEZ / Import / Export / Reverse Charge handling
        $this->guardSupportedSupplyCategory($supplyCategory);

        $companyReg = $this->resolveCompanyRegistration($companyRegistrationId);
        $supplierReg = $this->resolveSupplierRegistration($supplier, $supplierRegistrationId);

        $companyState = $companyReg->state;
        $supplierState = $supplierReg->state;

        if (!$companyState || trim((string) $companyState->gst_state_code) === '') {
            throw new \InvalidArgumentException('Selected Company GST Registration has no valid State Master GST code.');
        }
        if (!$supplierState || trim((string) $supplierState->gst_state_code) === '') {
            throw new \InvalidArgumentException("Selected Supplier GST Registration for '{$supplier->name}' has no valid State Master GST code.");
        }

        $companyCode = trim((string) $companyState->gst_state_code);
        $supplierCode = trim((string) $supplierState->gst_state_code);
        $taxType = ($companyCode === $supplierCode) ? 'CGST_SGST' : 'IGST';

        [$cgst, $sgst, $igst] = $this->splitTax($taxType, $totalTaxAmount);

        $snapshot = [
            'direction'                   => 'purchase',
            'supply_category'             => $supplyCategory,
            'company_registration_id'     => $companyReg->id,
            'company_gstin'               => $companyReg->gstin,
            'company_state_id'            => $companyState->id,
            'company_state_name'          => $companyState->state_name,
            'company_state_code'          => $companyCode,
            'party_registration_id'       => $supplierReg->id,
            'party_gstin'                 => $supplierReg->gstin,
            'party_state_id'              => $supplierState->id,
            'party_state_name'            => $supplierState->state_name,
            'party_state_code'            => $supplierCode,
            'place_of_supply_state_id'    => $supplierState->id,
            'place_of_supply_state_name'  => $supplierState->state_name,
            'place_of_supply_code'        => $supplierCode,
            'tax_type'                    => $taxType,
            'taxable_value'               => round($taxableValue, 2),
            'cgst_amount'                 => $cgst,
            'sgst_amount'                 => $sgst,
            'igst_amount'                 => $igst,
            'total_tax'                   => round($totalTaxAmount, 2),
            'grand_total'                 => round($taxableValue + $totalTaxAmount, 2),
            'line_rates'                  => $lineRates,
            'captured_at'                 => now()->toIso8601String(),
        ];

        return [
            'company_gst_registration_id' => $companyReg->id,
            'party_gst_registration_id'   => $supplierReg->id,
            'place_of_supply_state_id'    => $supplierState->id,
            'tax_type'                    => $taxType,
            'cgst_amount'                 => $cgst,
            'sgst_amount'                 => $sgst,
            'igst_amount'                 => $igst,
            'snapshot'                    => $snapshot,
        ];
    }

    /**
     * Determine GST tax split (CGST+SGST vs IGST) for a Sales document.
     * Uses Company GST Registration state vs Place of Supply state (which defaults
     * from Customer GST Registration state). Never uses Address state.
     *
     * @throws \InvalidArgumentException When required active registrations or states are missing
     */
    public function resolveForSales(
        ?int $companyRegistrationId,
        Customer $customer,
        ?int $customerRegistrationId,
        ?int $placeOfSupplyStateId,
        float $taxableValue,
        float $totalTaxAmount,
        array $lineRates = [],
        string $supplyCategory = self::SUPPLY_DOMESTIC_TAXABLE
    ): array {
        $this->guardSupportedSupplyCategory($supplyCategory);

        $companyReg = $this->resolveCompanyRegistration($companyRegistrationId);
        $customerReg = $this->resolveCustomerRegistration($customer, $customerRegistrationId);

        $companyState = $companyReg->state;
        $customerState = $customerReg->state;

        if (!$companyState || trim((string) $companyState->gst_state_code) === '') {
            throw new \InvalidArgumentException('Selected Company GST Registration has no valid State Master GST code.');
        }
        if (!$customerState || trim((string) $customerState->gst_state_code) === '') {
            throw new \InvalidArgumentException("Selected Customer GST Registration for '{$customer->name}' has no valid State Master GST code.");
        }

        $posState = $placeOfSupplyStateId
            ? StateMaster::find($placeOfSupplyStateId)
            : $customerState;

        if (!$posState || trim((string) $posState->gst_state_code) === '') {
            throw new \InvalidArgumentException('Place of Supply state is required and must have a valid GST State Code.');
        }

        $companyCode = trim((string) $companyState->gst_state_code);
        $posCode = trim((string) $posState->gst_state_code);
        $taxType = ($companyCode === $posCode) ? 'CGST_SGST' : 'IGST';

        [$cgst, $sgst, $igst] = $this->splitTax($taxType, $totalTaxAmount);

        $snapshot = [
            'direction'                   => 'sales',
            'supply_category'             => $supplyCategory,
            'company_registration_id'     => $companyReg->id,
            'company_gstin'               => $companyReg->gstin,
            'company_state_id'            => $companyState->id,
            'company_state_name'          => $companyState->state_name,
            'company_state_code'          => $companyCode,
            'party_registration_id'       => $customerReg->id,
            'party_gstin'                 => $customerReg->gstin,
            'party_state_id'              => $customerState->id,
            'party_state_name'            => $customerState->state_name,
            'party_state_code'            => trim((string) $customerState->gst_state_code),
            'place_of_supply_state_id'    => $posState->id,
            'place_of_supply_state_name'  => $posState->state_name,
            'place_of_supply_code'        => $posCode,
            'tax_type'                    => $taxType,
            'taxable_value'               => round($taxableValue, 2),
            'cgst_amount'                 => $cgst,
            'sgst_amount'                 => $sgst,
            'igst_amount'                 => $igst,
            'total_tax'                   => round($totalTaxAmount, 2),
            'grand_total'                 => round($taxableValue + $totalTaxAmount, 2),
            'line_rates'                  => $lineRates,
            'captured_at'                 => now()->toIso8601String(),
        ];

        return [
            'company_gst_registration_id' => $companyReg->id,
            'party_gst_registration_id'   => $customerReg->id,
            'place_of_supply_state_id'    => $posState->id,
            'tax_type'                    => $taxType,
            'cgst_amount'                 => $cgst,
            'sgst_amount'                 => $sgst,
            'igst_amount'                 => $igst,
            'snapshot'                    => $snapshot,
        ];
    }

    protected function resolveCompanyRegistration(?int $companyRegistrationId): CompanyGstRegistration
    {
        if ($companyRegistrationId) {
            $reg = CompanyGstRegistration::with('state')->where('status', 'Active')->find($companyRegistrationId);
            if ($reg) {
                return $reg;
            }
            throw new \InvalidArgumentException('Selected Company GST Registration is inactive or does not exist.');
        }

        $company = CompanySetting::first();
        $reg = $company
            ? CompanyGstRegistration::with('state')
                ->where('company_setting_id', $company->id)
                ->where('status', 'Active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first()
            : null;

        if (!$reg) {
            throw new \InvalidArgumentException('Company does not have an active GST Registration. Please configure it in Company Settings.');
        }

        return $reg;
    }

    protected function resolveSupplierRegistration(Supplier $supplier, ?int $supplierRegistrationId): SupplierGstRegistration
    {
        if ($supplierRegistrationId) {
            $reg = SupplierGstRegistration::with('state')
                ->where('supplier_id', $supplier->id)
                ->where('status', 'Active')
                ->find($supplierRegistrationId);
            if ($reg) {
                return $reg;
            }
            throw new \InvalidArgumentException("Selected GST Registration for Supplier '{$supplier->name}' is inactive or invalid.");
        }

        $reg = SupplierGstRegistration::with('state')
            ->where('supplier_id', $supplier->id)
            ->where('status', 'Active')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        if (!$reg) {
            throw new \InvalidArgumentException("Supplier '{$supplier->name}' does not have an active GST Registration. Cannot determine CGST/SGST vs IGST.");
        }

        return $reg;
    }

    protected function resolveCustomerRegistration(Customer $customer, ?int $customerRegistrationId): CustomerGstRegistration
    {
        if ($customerRegistrationId) {
            $reg = CustomerGstRegistration::with('state')
                ->where('customer_id', $customer->id)
                ->where('status', 'Active')
                ->find($customerRegistrationId);
            if ($reg) {
                return $reg;
            }
            throw new \InvalidArgumentException("Selected GST Registration for Customer '{$customer->name}' is inactive or invalid.");
        }

        $reg = CustomerGstRegistration::with('state')
            ->where('customer_id', $customer->id)
            ->where('status', 'Active')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        if (!$reg) {
            throw new \InvalidArgumentException("Customer '{$customer->name}' does not have an active GST Registration. Cannot determine CGST/SGST vs IGST.");
        }

        return $reg;
    }

    protected function splitTax(string $taxType, float $totalTax): array
    {
        $total = round($totalTax, 2);
        if ($taxType === 'IGST') {
            return [0.00, 0.00, $total];
        }
        $cgst = round($total / 2, 2);
        $sgst = round($total - $cgst, 2);
        return [$cgst, $sgst, 0.00];
    }

    protected function guardSupportedSupplyCategory(string $supplyCategory): void
    {
        if ($supplyCategory !== self::SUPPLY_DOMESTIC_TAXABLE) {
            throw new \InvalidArgumentException("Supply category '{$supplyCategory}' is not supported yet; only Domestic Taxable supply is enabled.");
        }
    }
}
