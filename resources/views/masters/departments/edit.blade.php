@extends('layouts.app')
@section('title', 'Edit Department')
@section('content')
    <div class="container-fluid px-0" style="max-width: 600px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Department</h2>
                <p class="page-subtitle">Update department details.</p>
            </div>
            <a href="{{ route('masters.departments.index') }}" class="btn btn-outline-secondary"><i
                    class="bi bi-arrow-left me-1"></i> Back</a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.departments.update', $department) }}" method="POST">
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <label class="form-label required">Code</label>
                        <input type="text" name="code" class="form-control @error('code') is-invalid @enderror"
                            value="{{ old('code', $department->code) }}" placeholder="e.g. DEPT-QC" required>
                        @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label required">Department Name</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                            value="{{ old('name', $department->name) }}" placeholder="e.g. Quality Control" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Plant</label>
                        <select name="plant_id" class="form-select @error('plant_id') is-invalid @enderror">
                            <option value="">Select Plant</option>
                            @foreach($plants as $p)
                                <option value="{{ $p->id }}" {{ (string) old('plant_id', $department->plant_id) === (string) $p->id ? 'selected' : '' }}>
                                    {{ $p->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('plant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department Head</label>
                        <input type="text" name="department_head" class="form-control @error('department_head') is-invalid @enderror"
                            value="{{ old('department_head', $department->department_head ?? $department->head_of_department) }}"
                            placeholder="Name of Manager / Lead">
                        @error('department_head') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2"
                            placeholder="Optional department notes...">{{ old('description', $department->description) }}</textarea>
                        @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-check mb-4">
                        <input type="hidden" name="status" value="Inactive">
                        <input class="form-check-input" type="checkbox" name="status" value="Active" id="editDeptPageActive"
                            {{ old('status', $department->status) === 'Active' ? 'checked' : '' }}>
                        <label class="form-check-label fw-semibold" for="editDeptPageActive">Active</label>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('masters.departments.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this Department?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection