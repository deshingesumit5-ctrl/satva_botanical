@extends('layouts.app')
@section('title', 'Product: ' . $product->name)
@section('content')
@php
    $uomSymbol = $product->baseUom->symbol ?? $product->baseUom->uom_code ?? '';
    $uomPrecision = max(0, min(4, (int) ($product->baseUom->decimal_precision ?? 2)));
    $lots = $product->stockLots->sortBy('id')->values();
@endphp
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h2 class="page-title mb-0">{{ $product->name }}</h2>
                    <span class="badge-status badge-status-{{ strtolower($product->status) }}">{{ $product->status }}</span>
                </div>
                <p class="page-subtitle">SKU: {{ $product->product_code }} | Material Type:
                    {{ $product->product_type ?? '-' }} | Category: {{ $product->category->name ?? 'None' }}</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.products.edit', $product) }}" class="btn btn-primary-sattva"><i
                        class="bi bi-pencil me-1"></i> Edit</a>
                <a href="{{ route('masters.products.index') }}" class="btn btn-outline-secondary"><i
                        class="bi bi-arrow-left me-1"></i> Back</a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">General Information, Pricing &amp; Location Mapping</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        <div class="row g-3">
                            <div class="col-md-4"><label class="text-muted small">Material Type</label>
                                <div class="fw-semibold">{{ $product->product_type ?? '-' }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Category</label>
                                <div class="fw-semibold">{{ $product->category->name ?? '-' }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Unit</label>
                                <div class="fw-semibold">{{ $product->baseUom->name ?? '-' }}
                                    ({{ $uomSymbol }})</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">HSN No</label>
                                <div class="fw-semibold">{{ $product->hsn_code ?: '-' }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">SKU</label>
                                <div class="fw-semibold">{{ $product->product_code }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Current Stock</label>
                                <div class="fw-semibold text-success">{{ number_format((float) ($currentStock ?? 0), $uomPrecision) }}
                                    {{ $uomSymbol }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Purchase Price</label>
                                <div class="fw-semibold">₹{{ number_format((float) ($product->purchase_price ?? 0), 2) }}
                                </div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Selling Price</label>
                                <div class="fw-semibold">₹{{ number_format((float) ($product->selling_price ?? 0), 2) }}
                                </div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">GST &amp; Cess</label>
                                <div class="fw-semibold">
                                    @if($product->gst_applicable ?? true)
                                        GST {{ rtrim(rtrim(number_format((float) ($product->gst_rate ?? 0), 2, '.', ''), '0'), '.') ?: '0' }}%
                                        @if($product->cess_applicable)
                                            <span class="text-muted small">(Cess: {{ number_format((float) ($product->cess_rate ?? 0), 2) }}%)</span>
                                        @endif
                                    @else
                                        Not Applicable
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Part Number</label>
                                <div class="fw-semibold">{{ $product->part_number ?? '0' }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Minimum Order Qty (MOQ)</label>
                                <div class="fw-semibold">{{ rtrim(rtrim(number_format((float) ($product->moq ?? 0), 4, '.', ''), '0'), '.') ?: '0' }}
                                    {{ $uomSymbol }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Min Order Alert Qty</label>
                                <div class="fw-semibold">{{ rtrim(rtrim(number_format((float) ($product->min_stock ?? 0), 4, '.', ''), '0'), '.') ?: '0' }}
                                    {{ $uomSymbol }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Default Warehouse</label>
                                <div class="fw-semibold">{{ $product->defaultWarehouse?->name ?? '-' }}</div>
                            </div>
                            <div class="col-md-4"><label class="text-muted small">Rack Number / Default Location</label>
                                <div class="fw-semibold">
                                    {{ $product->rack_number ?? '0' }}
                                    @if($product->defaultStorageLocation)
                                        <span class="text-muted small">({{ $product->defaultStorageLocation->name }})</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <hr class="my-3">
                        <div class="mb-3">
                            <label class="text-muted small">Description</label>
                            <p class="mb-0">{{ $product->description ?: 'No description provided.' }}</p>
                        </div>
                        <div class="mb-3">
                            <label class="text-muted small">Storage Instructions</label>
                            <p class="mb-0">{{ $product->storage_instructions ?: 'Standard room temperature storage.' }}</p>
                        </div>
                        <div>
                            <label class="text-muted small">Additional Remarks</label>
                            <p class="mb-0">{{ $product->remarks ?: '-' }}</p>
                        </div>
                    </div>
                </div>

                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold">Stock Lots</h6>
                        <span class="badge bg-light text-dark border">{{ $lots->count() }} {{ \Illuminate\Support\Str::plural('Lot', $lots->count()) }}</span>
                    </div>
                    <div class="card-sattva-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Lot Number</th>
                                        <th>Received Qty</th>
                                        <th>Available Qty</th>
                                        <th>Mfg Date</th>
                                        <th>Expiry Date</th>
                                        <th>QC Status</th>
                                        <th>Warehouse</th>
                                        <th>Storage Location</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($lots as $idx => $lot)
                                        <tr>
                                            <td>{{ $idx + 1 }}</td>
                                            <td class="fw-semibold">{{ $lot->lot_number }}</td>
                                            <td>{{ number_format((float) $lot->received_qty, $uomPrecision) }} {{ $uomSymbol }}</td>
                                            <td class="fw-semibold text-success">{{ number_format((float) $lot->available_qty, $uomPrecision) }} {{ $uomSymbol }}</td>
                                            <td>{{ $lot->mfg_date ? $lot->mfg_date->format('d-m-Y') : '-' }}</td>
                                            <td>{{ $lot->expiry_date ? $lot->expiry_date->format('d-m-Y') : '-' }}</td>
                                            <td><span class="badge bg-light text-dark border">{{ $lot->qc_status ?: '-' }}</span></td>
                                            <td>{{ $lot->warehouse?->name ?? '-' }}</td>
                                            <td>{{ $lot->storageLocation ? ($lot->storageLocation->location_code . ' - ' . $lot->storageLocation->name) : 'Warehouse-level' }}</td>
                                            <td><span class="badge-status badge-status-{{ strtolower($lot->status) === 'active' ? 'active' : 'inactive' }}">{{ $lot->status }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="text-center py-4 text-muted">No stock lots recorded for this product yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">More Options &amp; Compliance</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Shelf Life Applicable</span>
                                <span class="badge {{ ($product->shelf_life_applicable ?? ($product->shelf_life > 0)) ? 'bg-success' : 'bg-secondary' }}">
                                    {{ ($product->shelf_life_applicable ?? ($product->shelf_life > 0)) ? 'Yes' : 'No' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Shelf Life</span>
                                <span class="fw-semibold">
                                    {{ ($product->shelf_life_applicable ?? ($product->shelf_life > 0)) && $product->shelf_life ? $product->shelf_life . ' ' . ($product->shelf_life_unit ?: 'Months') : '-' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Alternate UOM</span>
                                <span class="fw-semibold">{{ $product->alternateUom ? $product->alternateUom->name . ' (' . $product->alternateUom->symbol . ')' : '-' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Conversion Factor</span>
                                <span class="fw-semibold">{{ $product->conversion_factor ? rtrim(rtrim((string) $product->conversion_factor, '0'), '.') : '-' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>GST Applicable</span>
                                <span class="badge {{ ($product->gst_applicable ?? true) ? 'bg-success' : 'bg-secondary' }}">{{ ($product->gst_applicable ?? true) ? 'Yes' : 'No' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Cess Applicable</span>
                                <span class="badge {{ $product->cess_applicable ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $product->cess_applicable ? ('Yes (' . number_format((float) ($product->cess_rate ?? 0), 2) . '%)') : 'No' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Saleable</span>
                                <span class="badge {{ $product->is_saleable ? 'bg-success' : 'bg-secondary' }}">{{ $product->is_saleable ? 'Yes' : 'No' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Batch Tracking</span>
                                <span class="badge {{ $product->batch_tracking ? 'bg-success' : 'bg-secondary' }}">{{ $product->batch_tracking ? 'Yes' : 'No' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>QC Testing Required</span>
                                <span class="badge {{ $product->qc_required ? 'bg-success' : 'bg-secondary' }}">{{ $product->qc_required ? 'Yes' : 'No' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Mfg Date Required</span>
                                <span class="badge {{ $product->manufacturing_date_required ? 'bg-success' : 'bg-secondary' }}">{{ $product->manufacturing_date_required ? 'Yes' : 'No' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>Expiry Date Required</span>
                                <span class="badge {{ $product->expiry_date_required ? 'bg-success' : 'bg-secondary' }}">{{ $product->expiry_date_required ? 'Yes' : 'No' }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
