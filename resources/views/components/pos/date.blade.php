@props([
    'name' => 'tanggal',
    'id' => null,          // prop eksplisit: tanpa ini id dari halaman hilang
    'value' => null,
    'label' => null,
    'placeholder' => 'Pilih tanggal',
    'width' => 'w-auto',
    'range' => false,      // true = rentang (dari–sampai) dengan satu tombol
])

@php
    $id = $id ?? ('tgl-' . preg_replace('/[^a-z0-9]+/i', '-', $name));
    $val = (string) ($value ?? request($name, ''));
@endphp

<div class="{{ $width }}">
    @if($label)
        <label class="pos-label" for="{{ $id }}">{{ $label }}</label>
    @endif
    <input type="text" id="{{ $id }}" name="{{ $name }}" value="{{ $val }}"
           class="pos-input" placeholder="{{ $placeholder }}"
           data-datepicker @if($range) data-date-range="true" @endif
           autocomplete="off" aria-label="{{ $label ?? $placeholder }}">
</div>