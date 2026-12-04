@extends('layouts.app')
@section('title', 'Edit Bulk Location Generation - ' . $log->generation_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Bulk Location Generation</h2>
                <p class="page-subtitle">Modify generation configuration or remarks for <strong>{{ $log->generation_code }}</strong>.</p>
            </div>
            <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        @if($errors->any())
            <div class="alert alert-danger mb-3">
                <ul class="mb-0 small">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.bulk-locations.update', $log) }}" method="POST" id="bulkGenForm">
                    @csrf
                    @method('PUT')
                    @include('masters.bulk-locations._form', [
                        'isEdit'             => true,
                        'isPreviewEditable'  => $isPreviewEditable,
                        'nextGenerationCode' => $nextGenerationCode ?? $log->generation_code,
                    ])
                </form>
            </div>
        </div>
    </div>
@endsection
