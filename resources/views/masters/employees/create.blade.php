@extends('layouts.app')
@section('title', 'Create Employee')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Create Employee</h2>
            <p class="page-subtitle">Add an employee record before creating an ERP login account in User Master.</p>
        </div>
        <a href="{{ route('masters.employees.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.employees.store') }}" method="POST" data-keep-status-select="1">
                @csrf
                @include('masters.employees._form')
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.employees.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Create Employee</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
