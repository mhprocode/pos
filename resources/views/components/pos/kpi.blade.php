@props([
    'label',
    'value',
    'icon' => 'fa-solid fa-chart-simple',
    'tone' => 'default',   // default | positive | negative | caution | info
    'hint' => null,
    'counter' => null,     // kunci di payload `counters` server, mis. "omset"
    'format' => null,      // rupiah | tanda | ringkas | angka | count
    'live' => false,       // true = nilainya datang dari payload DataTables
])

@php
    $busy = $live && $counter !== null;
    $render = fn ($raw) => match ($format) {
        'rupiah' => \App\Support\Angka::rupiah($raw),
        'tanda' => \App\Support\Angka::rupiahTanda($raw),
        'ringkas' => \App\Support\Angka::rupiahRingkas($raw),
        'angka' => \App\Support\Angka::angka($raw),
        'count' => \App\Support\Angka::angka($raw),
        default => is_string($raw) ? $raw : \App\Support\Angka::angka($raw),
    };
    $teks = $busy ? '' : $render($value);
@endphp

<div class="pos-kpi @if($tone !== 'default') is-{{ $tone }} @endif" @if($busy) aria-busy="true" @endif>
    <div class="pos-kpi-icon"><i class="{{ $icon }}" aria-hidden="true"></i></div>
    <div class="pos-kpi-body">
        <span class="pos-kpi-label">{{ $label }}</span>

        {{--
            Nilai dicetak SATU kali. Versi sebelumnya menulis {{ $teks }} di
            dalam atribut sekaligus di dalam badan elemen, sehingga kartu
            menampilkan "Rp 1.515.000 Rp 1.515.000" dan selalu terlihat
            terpotong.
        --}}
        <div class="pos-kpi-value"
             @if($busy) data-kpi="{{ $counter }}" data-kpi-format="{{ $format }}" @endif>{{ $teks }}</div>

        @if($hint || $busy)
            <div class="pos-kpi-hint" @if($busy) data-kpi-hint="{{ $counter }}" @endif>
                @if($busy){{ $hint ?? 'Memuat…' }}@else
                    {{ $hint }}
                @endif
            </div>
        @endif
    </div>
</div>