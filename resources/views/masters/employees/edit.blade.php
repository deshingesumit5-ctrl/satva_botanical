@extends('layouts.app')
@section('title', 'Edit Employee')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Employee: {{ $employee->employee_name }}</h2>
            <p class="page-subtitle">Employee Code: {{ $employee->employee_code }}</p>
        </div>
        <a href="{{ route('masters.employees.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.employees.update', $employee) }}" method="POST" data-keep-status-select="1">
                @csrf
                @method('PUT')
                @include('masters.employees._form', ['employee' => $employee])
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.employees.index') }}" class="btn btn-light">Cancel</a>
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Update employee record?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
