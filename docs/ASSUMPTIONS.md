# Architecture Decisions & Assumptions

This document lists all system assumptions, configurable defaults, and architectural decisions made for the **Sattva Botanical Manufacturing ERP**, as mandated by Section 0 of the development specification.

---

## 1. Zero Hardcoding Policy

- **Botanical / Chemical Agnosticism**:
  - The application logic contains zero hardcoded references to specific botanical products, chemicals, extracts, solvents, or stage names.
  - Garcinia Cambogia (Water/Ethanol extraction, HCA 60%) is loaded strictly as demo seed data via `DemoGarciniaSeeder.php` through standard master records (`ProductCategory`, `Product`, `Material`, `Uom`, `Stage`, `Activity`, `Parameter`, `Recipe`, `RecipeStage`, etc.).
  - The system dynamically supports any botanical extraction process (Curcumin, Ashwagandha, Green Tea, Boswellia, Piperine, etc.) defined dynamically through the UI.

- **Process Loss Tolerance (Document Step 25 & Rule 6)**:
  - Numeric process loss percentages are **never hardcoded** in application logic.
  - Tolerances are maintained dynamically in the `process_loss_tolerances` table by Product Category and Stage Type (Extraction, Filtration, Concentration, Precipitation, Drying, Milling, Blending).
  - The mass balance reconciliation engine computes:
    $$\text{Total Input Qty} - (\text{Main Product Qty} + \text{By-Product Qty} + \text{Recovered Solvent Qty} + \text{Waste Qty}) = \text{Unaccounted Difference}$$
  - The calculated unaccounted difference is displayed transparently alongside the category-configured tolerance without arbitrary hardcoded rejection.

---

## 2. Inventory & Stock Valuation

- **Valuation Method**:
  - The default stock valuation method is **FIFO (First-In, First-Out)**, matching standard pharmaceutical and herbal manufacturing GMP guidelines.
  - Stock lots are ordered by inward receipt date (`created_at` / `receipt_date`) and lot ID.
  - Stock ledger entries (`stock_ledgers`) record both physical quantity and valuation rate (`unit_cost`) for every inward, issue, transfer, return, and adjustment.

- **Storage Hierarchy**:
  - `Plant` $\rightarrow$ `Warehouse` $\rightarrow$ `StorageLocation` (Bin / Rack / Pallet).
  - Warehouses are segmented by functional types: `Raw Material`, `Chemical & Solvent`, `Work in Progress`, `Finished Goods`, `Quarantine`, `Rejection`.

- **QC Gate on Stock Lots**:
  - When raw materials or intermediate products require QC inspection, the created `StockLot` is marked as `Quarantine` / `QC Pending`.
  - Only lots with `qc_status = 'QC Approved'` are eligible for production allocation or customer dispatch.

---

## 3. Production & Batch Execution

- **Standard Batch Size Scaling**:
  - Standard recipes are defined for a canonical batch size (e.g. 1,000 kg).
  - When launching a production batch with a planned output $Q$, all recipe stage input quantities and parameter targets are scaled proportionately:
    $$\text{Required Quantity} = \text{Recipe Input Qty} \times \left(\frac{Q}{\text{Recipe Standard Batch Size}}\right)$$

- **Batch Numbering**:
  - Default batch format is generated dynamically via `DocumentNumberService`: `BAT-YYYYMM-XXXX` (e.g. `BAT-202611-0001`), configurable in System Settings $\rightarrow$ Document Numbering.

- **Stage Execution Lifecycle**:
  - Stages progress sequentially: `Pending` $\rightarrow$ `In Progress` $\rightarrow$ `QC Inspection` $\rightarrow$ `Completed`.
  - Operators record start/end timestamps, actual input lots consumed, environmental/operational parameter readings, output lots generated, recovered solvents, and solid/liquid wastes.

---

## 4. Security, Access Control & Sessions

- **Custom RBAC Matrix**:
  - Standard Laravel session authentication without heavy third-party packages (Spatie).
  - 13 pre-seeded functional roles: Super Admin, Plant Admin, Master Admin, Recipe Admin, Recipe Approver, Production Planner, Production Supervisor, Store Manager, Purchase Manager, QC Manager, Sales Manager, Accounts User, Viewer.
  - Granular permissions mapped across modules: `view`, `create`, `edit`, `delete`, `approve`.
  - Super Admin (`role_code = 'super_admin'`) possesses unrestricted access across all routes and actions.

- **Session Timeout**:
  - Default session inactivity timeout is configured at **120 minutes** in `system_settings` (`session_timeout_minutes`).

- **Rate Limiting**:
  - Login attempts are throttled to **5 attempts per minute** per IP address/username to prevent brute-force attacks.

- **Destructive Actions Safety**:
  - All edit, delete, cancel, approve, reject, hold, and close operations require explicit user confirmation through the standardized 380×380px square confirmation banner modal with CSRF-protected POST/DELETE forms.
  - Foreign key safety: Records referenced in existing transactions cannot be hard-deleted; users are offered safe deactivation instead.

---

## 5. Commercial, Costing & Currency

- **Currency**:
  - Indian Rupee (`INR` / `₹`) with standard 2-decimal financial formatting (`d-m-Y` date format).

- **Cost Allocation Engine**:
  - Monthly overhead expenses (Electricity, Fuel & Biomass, Direct Labor, Maintenance, QC Testing, Depreciation, Water, Rent) are pooled and allocated across completed batches based on batch production weight or operating hours.
  - Batch Cost Summary aggregates:
    $$\text{Total Batch Cost} = \text{Raw Material Cost} + \text{Solvent Net Cost} + \text{Overhead Allocation}$$
    $$\text{Unit Cost per KG} = \frac{\text{Total Batch Cost}}{\text{Final Output Quantity}}$$

---

## 6. UOM, Material Category & State Master Architecture Decisions (2026-11-22 Spec Implementation)

### 6.1 UOM Master & Conversion Policy
- **Classification Only, Zero Calculations**:
  - `uoms.uom_type` classifies units into `Weight`, `Volume`, `Quantity / Count`, `Time`, `Temperature`, `Pressure`, `Length`, `Area`, and `Other`.
  - Base UOM and Conversion Factor inputs were removed from all UOM screens (`UomController`, `masters/uoms/*`); existing database columns and values (`uoms.base_uom_id`, `uoms.conversion_factor`, `products.conversion_factor`, `materials.conversion_factor`) remain untouched per the additive-only policy.
  - Existing conversion factor fields outside UOM Master (`MaterialController` lines 79/136 & `Material::$casts['conversion_factor']`, `StoreProductRequest`/`UpdateProductRequest` lines 72/60 & `Product::$fillable['conversion_factor']` & `masters/products/_form.blade.php:231`, plus `Uom::baseUom()` relation) were left untouched and NOT extended.
- **Process vs Stock Unit Auto-Eligibility**:
  - Creating a new UOM sets `is_stock_unit = true` automatically for `Weight`, `Volume`, `Quantity / Count`, `Length`, `Area`, and `Other`, and `is_stock_unit = false` (process unit) for `Time`, `Temperature`, and `Pressure`. Existing seeded/custom process units (`PH`, `PCT`, `BRIX`, `RPM`) retain their rows with `uom_type = 'Other'`.
- **Precision Validation**:
  - `App\Rules\UomDecimalPrecision` validates new/edited quantity entries against the selected UOM's `decimal_precision` (`0–4`) using the message `"Quantity in {CODE} allows up to {N} decimal places."`, without altering historical stored values.

### 6.2 Material Category Master ("As Required" Decision)
- **"As Required" Flag Behavior**:
  - In `MATERIAL_CATEGORY_MASTER_Sattva_Botanical.pdf`, several matrix cells are specified as *"As Required"* (indicating the category permits that role/process when an individual material needs it, rather than forbidding it).
  - Accordingly, all `"As Required"` cells in the 12 seeded categories (`RM`, `CHEM`, `SOL`, `WATER`, `CONS`, `PACK`, `WIP`, `REC`, `BYP`, `SPENT`, `WASTE`, `FG`) are seeded as **`true` (ENABLED)** so the category never blocks valid material-level roles, and `EligibilityService` combines category applicability with material-level controls (`is_saleable` for Sales, `qc_required` for QC).
- **Generic Foreign-Key Usage Check**:
  - `App\Services\ForeignKeyUsageService` dynamically scans MySQL `information_schema.KEY_COLUMN_USAGE` (with SQLite `PRAGMA foreign_key_list` fallback) and ignores soft-deleted child records so referenced records can only be deactivated and never hard-deleted.

### 6.3 State Master & GST Tax Determination Integration
- **GST Reference Data Verification**:
  - The 38 seeded entries (`01` Jammu & Kashmir through `38` Ladakh, including `28` Andhra Pradesh [Before Division] seeded as `Inactive` and `97` Other Territory seeded as `SPECIAL_REFERENCE`) were verified against the State Master specification document.
  - `SPECIAL_REFERENCE` entries (`97 - Other Territory`) are excluded from normal state dropdowns unless the user explicitly enables the *"Include special reference entries"* toggle (or an existing record already references it).
  - `App\Support\IndianStates` was removed from all active controllers and views (`SupplierController`, `masters/suppliers/*`) and replaced by `StateMaster`.
- **Separate Address State & Multi-State GST Registrations**:
  - Physical/registered office address `state_id` is stored separately on `company_settings`, `plants`, `suppliers`, and `customers`, while multi-row GSTIN registrations are stored in `company_gst_registrations`, `supplier_gst_registrations`, and `customer_gst_registrations`.
  - Address State and GST Registration State are completely independent: a supplier or customer with an office address in one state can hold multiple GST registrations in other states.
  - All migrated existing `company_settings`, `suppliers`, and `customers` records matched cleanly to `state_master` with **zero unmigrated state names or GSTINs**.
- **Tax Determination & Domestic Taxable Supply Assumption**:
  - `App\Services\GstTaxTypeResolver` determines `CGST_SGST` vs `IGST` exclusively by comparing `CompanyGstRegistration -> StateMaster.gst_state_code` against `SupplierGstRegistration -> StateMaster.gst_state_code` (Purchase) or `Place of Supply State -> StateMaster.gst_state_code` (Sales, defaulting from Customer GST Registration). Address state is never consulted.
  - **Current Scope**: Only **`DOMESTIC_TAXABLE`** supplies are active in this phase. `GstTaxTypeResolver::guardSupportedSupplyCategory()` provides the explicit extension point for future `SEZ`, `IMPORT`, `EXPORT`, `EXEMPT`, or `REVERSE_CHARGE` tax determination rules without rewriting PO/Invoice controllers.
  - **Snapshot Immutability**: POs, Purchase Invoices, Sales Orders, and Sales Invoices persist `company_gst_registration_id`, `party_gst_registration_id`, `place_of_supply_state_id`, `tax_type`, and a full JSON `tax_snapshot` so later edits to `state_master` or party GST registrations do not rewrite historical or approved documents.

