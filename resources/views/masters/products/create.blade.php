@extends('layouts.app')
@section('title', 'Create Product')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Create Product</h2>
            <p class="page-subtitle">Register botanical extract, WIP, raw material or saleable product.</p>
        </div>
        <a href="{{ route('masters.products.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.products.store') }}" method="POST" data-keep-status-select="1">
                @csrf
                @include('masters.products._form')

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.products.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Create</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const whMap = @json($materialTypeWarehouseMap ?? []);
    const qtyInput = document.getElementById('openingQuantityInput');
    const typeSelect = document.getElementById('productMaterialType');
    const whWrap = document.getElementById('openingWarehouseWrap');
    const whSelect = document.getElementById('openingWarehouseSelect');

    function syncWarehouseVisibility() {
        if (!qtyInput || !typeSelect || !whWrap || !whSelect) return;
        const qty = parseFloat(qtyInput.value || '0');
        const mType = typeSelect.value || '';
        const resolvedId = mType ? whMap[mType] : null;
        const needsManualWarehouse = qty > 0 && !resolvedId;

        if (needsManualWarehouse) {
            whWrap.classList.remove('d-none');
            whSelect.setAttribute('required', 'required');
        } else {
            whWrap.classList.add('d-none');
            whSelect.removeAttribute('required');
        }
    }

    if (qtyInput && typeSelect) {
        qtyInput.addEventListener('input', syncWarehouseVisibility);
        qtyInput.addEventListener('change', syncWarehouseVisibility);
        typeSelect.addEventListener('change', syncWarehouseVisibility);
        syncWarehouseVisibility();
    }
})();
</script>
@endsection
