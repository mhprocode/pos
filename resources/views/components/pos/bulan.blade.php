@props([
    'name' => 'bulan',
    'id' => null,          // prop eksplisit: tanpa ini id dari halaman hilang
    'value' => null,
    'label' => 'Bulan',
    'width' => 'w-[11rem]',
])

@php
    $id = $id ?? ('bln-' . $name);
    $val = (string) ($value ?? request($name, now()->format('Y-m')));
@endphp

<div class="{{ $width }}">
    <label class="pos-label" for="{{ $id }}">{{ $label }}</label>
    <input type="month" id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" class="pos-input"
           autocomplete="off" aria-label="{{ $label }}">
</div>