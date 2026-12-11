@props([
    'dari' => 'dari',
    'sampai' => 'sampai',
    'label' => 'Periode',
    'valueDari' => null,
    'valueSampai' => null,
])

@php
    $idA = 'tgl-' . $dari;
    $idB = 'tgl-' . $sampai;
    $vA = (string) ($valueDari ?? request($dari, ''));
    $vB = (string) ($valueSampai ?? request($sampai, ''));
@endphp

{{--
    Satu kalender untuk dua parameter. Kalau dibuat sebagai dua input terpisah,
    mengisi satu tidak pernah mengisi yang lain dan hasil filternya bisa
    "dari 5 Oktober" tanpa "sampai" — rentang terbuka yang tidak disengaja.
    data-date-range membuat kedua input berbagi satu kalender.-
--}}
<div>
    <label class="pos-label" for="{{ $idA }}">{{ $label }}</label>
    <div class="flex items-center gap-1.5">
        <input type="text" id="{{ $idA }}" name="{{ $dari }}" value="{{ $vA }}"
               class="pos-input" style="min-width:8.5rem"
               data-datepicker data-date-range data-date-pair="{{ $idB }}"
               placeholder="Dari" autocomplete="off" aria-label="Tanggal mulai">
        <span class="text-xs font-bold text-[var(--fg-subtle)]" aria-hidden="true">s/d</span>
        <input type="text" id="{{ $idB }}" name="{{ $sampai }}" value="{{ $vB }}"
               class="pos-input" style="min-width:8.5rem"
               data-datepicker data-date-range data-date-pair="{{ $idA }}"
               placeholder="Sampai" autocomplete="off" aria-label="Tanggal akhir">
    </div>
</div>