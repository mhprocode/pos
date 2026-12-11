@props([
    'name',
    'id' => null,          // HARUS jadi prop: tanpa ini id="trx-status" dari
                           // halaman masuk ke $attributes yang tidak pernah
                           // dirender, select diam-diam ber-id "sel-<name>"
                           // dan listener filter di tabel server-side mati.
    'options' => [],       // [value => label], [['value','label']], atau Collection Model
    'optionValue' => null, // kunci value jika options adalah collection/object (mis. 'id')
    'optionLabel' => null, // kunci label jika options adalah collection/object (mis. 'nama')
    'value' => null,
    'placeholder' => 'Semua',
    'label' => null,
    'width' => 'w-full',
    'clear' => true,
])

@php
    $id = $id ?? ('sel-' . preg_replace('/[^a-z0-9]+/i', '-', $name));
    $opts = [];
    foreach ($options as $k => $v) {
        if (is_object($v)) {
            $valKey = $optionValue ?? (isset($v->id) ? 'id' : (isset($v->value) ? 'value' : null));
            $lblKey = $optionLabel ?? (isset($v->nama) ? 'nama' : (isset($v->name) ? 'name' : (isset($v->label) ? 'label' : null)));
            $ov = $valKey ? (string) ($v->{$valKey} ?? '') : (string) $k;
            $ol = $lblKey ? (string) ($v->{$lblKey} ?? '') : (string) ($v->nama ?? $v->name ?? $v->label ?? $v);
            $opts[$ov] = $ol;
        } elseif (is_array($v)) {
            $valKey = $optionValue ?? (isset($v['value']) ? 'value' : (isset($v['id']) ? 'id' : null));
            $lblKey = $optionLabel ?? (isset($v['label']) ? 'label' : (isset($v['nama']) ? 'nama' : (isset($v['name']) ? 'name' : null)));
            $ov = $valKey ? (string) ($v[$valKey] ?? '') : (string) $k;
            $ol = $lblKey ? (string) ($v[$lblKey] ?? '') : (string) ($v['nama'] ?? $v['name'] ?? $v['label'] ?? '');
            $opts[$ov] = $ol;
        } else {
            $opts[(string) $k] = (string) $v;
        }
    }
    $val = (string) ($value ?? request($name, ''));
@endphp

<div class="{{ $width }}">
    @if($label)
        <label class="pos-label" for="{{ $id }}">{{ $label }}</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" class="pos-select" data-tom-select
            @if($clear) data-clearable="true" @endif
            aria-label="{{ $label ?? $placeholder }}">
        <option value="">{{ $placeholder }}</option>
        @foreach ($opts as $ov => $ol)
            <option value="{{ $ov }}" @selected((string) $ov === $val)>{{ $ol }}</option>
        @endforeach
    </select>
</div>