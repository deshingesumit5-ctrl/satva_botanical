@extends('layouts.app')
@section('title', 'Edit Product')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Product: {{ $product->name }}</h2>
            <p class="page-subtitle">Update specifications, pricing, GST and configuration.</p>
        </div>
        <a href="{{ route('masters.products.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.products.update', $product) }}" method="POST" data-keep-status-select="1">
                @csrf @method('PUT')
                @include('masters.products._form', ['product' => $product])

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.products.index') }}" class="btn btn-light">Cancel</a>
                    <button type="button" class="btn btn-primary-sattva" data-primary-submit="1"
                        onclick="confirmEdit('Do you want to update this Product?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
