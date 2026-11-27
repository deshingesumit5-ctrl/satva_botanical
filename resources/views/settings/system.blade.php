@extends('layouts.app')
@section('title', 'System Settings')
@section('content')
<div class="container-fluid px-0" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">System & Production Policy Settings</h2>
            <p class="page-subtitle">Configure session limits, inventory valuation defaults, Role & Access policies, and Supplier Master rules.</p>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('settings.system.update') }}" method="POST">
                @csrf @method('PUT')
                <input type="hidden" name="has_governance_settings" value="1">

                <h6 class="fw-bold text-uppercase text-success small mb-3">General & Inventory Defaults</h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label required">Session Timeout (Minutes)</label>
                        <input type="number" name="session_timeout_minutes" class="form-control" value="{{ old('session_timeout_minutes', $system->session_timeout_minutes ?? 120) }}" min="15">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required">Default Valuation Method</label>
                        <select name="valuation_method" class="form-select" required>
                            <option value="FIFO" {{ ($system->inventory_valuation_method ?? 'FIFO') === 'FIFO' ? 'selected' : '' }}>FIFO (First In First Out)</option>
                            <option value="Weighted Average" {{ ($system->inventory_valuation_method ?? 'Weighted Average') === 'Weighted Average' ? 'selected' : '' }}>Weighted Average Cost</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label required">Timezone</label>
                        <input type="text" name="timezone" class="form-control" value="{{ old('timezone', $system->default_timezone ?? 'Asia/Kolkata') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Currency</label>
                        <input type="text" name="currency" class="form-control" value="{{ old('currency', $system->default_currency ?? 'INR') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Date Format</label>
                        <input type="text" name="date_format" class="form-control" value="{{ old('date_format', $system->default_date_format ?? 'd-m-Y') }}">
                    </div>
                </div>

                <hr class="my-4">
                <h6 class="fw-bold text-uppercase text-success small mb-3">Roles, Access & Employee Integration</h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="allow_multi_role_assignment" value="1" id="cfgMultiRole"
                                {{ old('allow_multi_role_assignment', $system->allow_multi_role_assignment) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgMultiRole">Allow Multi-Role Assignment</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_role_permission_maker_checker" value="1" id="cfgPermMc"
                                {{ old('enable_role_permission_maker_checker', $system->enable_role_permission_maker_checker) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgPermMc">Permission Maker-Checker</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="auto_deactivate_user_on_employee_exit" value="1" id="cfgEmpExit"
                                {{ old('auto_deactivate_user_on_employee_exit', $system->auto_deactivate_user_on_employee_exit ?? true) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgEmpExit">Auto-Deactivate User on Employee Exit</label>
                        </div>
                    </div>
                </div>

                <hr class="my-4">
                <h6 class="fw-bold text-uppercase text-success small mb-3">Supplier Master Policies & Configurable Lists</h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_supplier_approval_workflow" value="1" id="cfgSupApproval"
                                {{ old('enable_supplier_approval_workflow', $system->enable_supplier_approval_workflow) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgSupApproval">Enable Supplier Approval Workflow</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_supplier_maker_checker" value="1" id="cfgSupMc"
                                {{ old('enable_supplier_maker_checker', $system->enable_supplier_maker_checker) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgSupMc">Supplier Maker-Checker</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="allow_manual_supplier_code" value="1" id="cfgSupCode"
                                {{ old('allow_manual_supplier_code', $system->allow_manual_supplier_code ?? true) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="cfgSupCode">Allow Manual Supplier Code</label>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Credit Limit Exceeded Action (PO)</label>
                        <select name="supplier_credit_limit_action" class="form-select">
                            @foreach(['Warn', 'Block', 'Ignore'] as $act)
                                <option value="{{ $act }}" {{ old('supplier_credit_limit_action', $system->supplier_credit_limit_action ?? 'Warn') === $act ? 'selected' : '' }}>{{ $act }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Attachment Size Limit (MB)</label>
                        <input type="number" name="attachment_size_limit_mb" class="form-control" min="1" max="50" value="{{ old('attachment_size_limit_mb', $system->attachment_size_limit_mb ?? 10) }}">
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label">Supplier Types (comma or newline separated)</label>
                        <textarea name="supplier_types_text" rows="3" class="form-control small">{{ old('supplier_types_text', implode("\n", \App\Models\SystemSetting::supplierTypes())) }}</textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Business Types</label>
                        <textarea name="supplier_business_types_text" rows="3" class="form-control small">{{ old('supplier_business_types_text', implode("\n", \App\Models\SystemSetting::businessTypes())) }}</textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Payment Terms Options</label>
                        <textarea name="supplier_payment_terms_text" rows="3" class="form-control small">{{ old('supplier_payment_terms_text', implode("\n", \App\Models\SystemSetting::paymentTermsOptions())) }}</textarea>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Do you want to update System Settings?', this.closest('form'))">Save System Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
