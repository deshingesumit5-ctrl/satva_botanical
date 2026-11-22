@extends('layouts.app')
@section('title', 'Add Company')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add Company Master</h2>
                <p class="page-subtitle">Configure legal entity, registered state, and multi-state GST registrations.</p>
            </div>
            <a href="{{ route('masters.companies.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.companies.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @include('masters.companies._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.companies.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Save Company</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
