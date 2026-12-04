@extends('layouts.app')
@section('title', 'Category Details — ' . $category->name)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $category->name }} @if($category->code)<span class="text-muted fs-5">({{ $category->code }})</span>@endif</h2>
                <p class="page-subtitle mb-0">Product category properties and linked product count.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.categories.edit', $category) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.categories.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Category Name</span><strong>{{ $category->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Category Code</span><strong>{{ $category->code ?: '-' }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$category->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Display Order</span><strong>{{ $category->display_order }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Total Products</span><strong>{{ $category->products_count ?? 0 }}</strong></div>
                </div>
            </div>
        </div>
    </div>
@endsection
