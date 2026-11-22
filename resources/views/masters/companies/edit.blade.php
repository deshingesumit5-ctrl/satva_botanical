@extends('layouts.app')
@section('title', 'Edit Company — ' . ($company->company_code ?? $company->id))
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Company — {{ $company->company_name }}</h2>
                <p class="page-subtitle">Update company profile, addresses, and GST registrations.</p>
            </div>
            <a href="{{ route('masters.companies.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.companies.update', $company) }}" method="POST" enctype="multipart/form-data">
                    @csrf @method('PUT')
                    @include('masters.companies._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.companies.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Update this Company?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
