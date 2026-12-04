@extends('layouts.app')
@section('title', 'New Bulk Location Generation')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Generate Storage Locations</h2>
                <p class="page-subtitle">Select an active warehouse and confirmed structure to preview or start Initial / Incremental generation.</p>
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
                <form action="{{ route('masters.bulk-locations.store') }}" method="POST" id="bulkGenForm">
                    @csrf
                    @include('masters.bulk-locations._form', [
                        'isEdit'             => false,
                        'isPreviewEditable'  => true,
                        'nextGenerationCode' => $nextGenerationCode ?? \App\Models\LocationGenerationLog::generateNextCode(),
                    ])
                </form>
            </div>
        </div>
    </div>
@endsection
