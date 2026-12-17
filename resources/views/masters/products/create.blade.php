@extends('layouts.app')
@section('title', 'Create Product')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Product Master &ndash; Create Product</h2>
            <p class="page-subtitle">Register botanical extract, WIP, raw material or saleable product.</p>
        </div>
        <a href="{{ route('masters.products.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.products.store') }}" method="POST" data-keep-status-select="1">
                @csrf
                <input type="hidden" name="save_action" id="productSaveActionInput" value="save">
                @include('masters.products._form')

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.products.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-outline-success" data-save-and-new-btn="1"
                        name="save_action" value="save_and_new"
                        onclick="document.getElementById('productSaveActionInput').value='save_and_new';">
                        <i class="bi bi-plus-lg me-1"></i> Save &amp; New
                    </button>
                    <button type="submit" class="btn btn-primary-sattva" data-primary-submit="1"
                        name="save_action" value="save"
                        onclick="document.getElementById('productSaveActionInput').value='save';">
                        <i class="bi bi-check2-circle me-1"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
