@props([
    'warehouses' => collect(),
    'selected' => [],
    'name' => 'warehouse_ids',
    'id' => null,
    'placeholder' => 'Select Warehouses',
    'required' => false,
    'disabled' => false,
    'size' => '',
    'showChips' => true,
    'trackPresence' => false,
])

@php
    $pickerId = $id ?: ('multiWhPicker_' . uniqid('', true));
    $pickerId = str_replace('.', '_', $pickerId);
    $selectedIds = collect((array) $selected)->map(fn ($v) => (string) $v)->filter(fn ($v) => $v !== '')->unique()->values()->all();
    $baseName = rtrim((string) $name, '[]');
    $inputName = $baseName . '[]';
    $toggleSizeClass = $size === 'sm' ? 'form-select-sm' : '';
    $selectedItems = collect($warehouses)->filter(fn ($wh) => in_array((string) $wh->id, $selectedIds, true))->values();
    $selectedCount = $selectedItems->count();
    $summaryLabel = $selectedCount === 0
        ? $placeholder
        : ($selectedCount === 1
            ? trim(($selectedItems->first()->code ? $selectedItems->first()->code . ' - ' : '') . $selectedItems->first()->name)
            : $selectedCount . ' warehouses selected');
@endphp

<div {{ $attributes->merge(['class' => 'position-relative multi-wh-picker', 'id' => $pickerId]) }}
    data-placeholder="{{ $placeholder }}"
    data-required="{{ $required ? '1' : '0' }}"
    data-disabled="{{ $disabled ? '1' : '0' }}"
    data-show-chips="{{ $showChips ? '1' : '0' }}">
    @if($trackPresence)
        <input type="hidden" name="has_{{ $baseName }}" value="1">
    @endif

    <button type="button"
        class="form-select {{ $toggleSizeClass }} text-start d-flex align-items-center justify-content-between multi-wh-toggle"
        aria-expanded="false"
        {{ $disabled ? 'disabled' : '' }}>
        <span class="text-truncate multi-wh-summary {{ $selectedCount > 0 ? '' : 'text-muted' }}">{{ $summaryLabel }}</span>
    </button>

    <div class="multi-wh-chips d-flex flex-wrap gap-1 mt-1 {{ ($showChips && $selectedCount > 0) ? '' : 'd-none' }}">
        @if($showChips && $selectedCount > 0)
            @foreach($selectedItems as $sWh)
                @php $sLabel = trim(($sWh->code ? $sWh->code . ' - ' : '') . $sWh->name); @endphp
                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1 multi-wh-chip" data-value="{{ $sWh->id }}">
                    <span class="text-truncate" style="max-width: 170px;">{{ $sLabel }}</span>
                    @if(!$disabled)
                        <button type="button" class="btn-close multi-wh-chip-remove" data-value="{{ $sWh->id }}" style="font-size: 0.5rem;" aria-label="Remove {{ $sLabel }}"></button>
                    @endif
                </span>
            @endforeach
        @endif
    </div>

    <div class="d-none multi-wh-inputs">
        @foreach($warehouses as $wh)
            @php
                $whId = (string) $wh->id;
                $whLabel = trim(($wh->code ? $wh->code . ' - ' : '') . $wh->name);
                $whSearch = mb_strtolower($whLabel . ' ' . ($wh->city ?? '') . ' ' . ($wh->display_type ?? $wh->type ?? ''));
            @endphp
            <input type="checkbox"
                class="multi-wh-input"
                name="{{ $inputName }}"
                value="{{ $whId }}"
                data-code="{{ $wh->code }}"
                data-name="{{ $wh->name }}"
                data-label="{{ $whLabel }}"
                data-search="{{ $whSearch }}"
                {{ in_array($whId, $selectedIds, true) ? 'checked' : '' }}
                {{ $disabled ? 'disabled' : '' }}>
        @endforeach
    </div>
</div>
