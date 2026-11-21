@extends('layouts.app')
@section('title', 'Create Supplier')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Create Supplier</h2>
            <p class="page-subtitle">Register vendor, botanical collector or solvent distributor.</p>
        </div>
        <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.suppliers.store') }}" method="POST" data-keep-status-select="1">
                @csrf
                @include('masters.suppliers._form')

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.suppliers.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Create</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('masters.suppliers._picker_script')
@endsection
