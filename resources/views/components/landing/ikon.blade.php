@props(['nama'])

{{--
    Ikon garis 24x24 untuk tautan di kartu outlet.

    Warna dan tebal garis ikut currentColor, jadi ikon otomatis sesuai tombol
    tempatnya menempel tanpa satu pun kelas warna tambahan.
--}}
@php
    $jalur = [
        'peta' => '<path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.6"/>',
        'wa' => '<path d="M20.5 11.7a8.5 8.5 0 0 1-12.5 7.5L3.5 20.5l1.3-4.4a8.5 8.5 0 1 1 15.7-4.4Z"/><path d="M9 9.3c.3 2.4 2.6 4.6 5 5l.9-1.5 2 .9-.3 1.4c-2.9.7-6.7-2.9-7.5-6.1l1.4-.4.9 1.9Z"/>',
        'telepon' => '<path d="M6.2 3.8h2.4l1.3 3.3-1.7 1.2a11 11 0 0 0 5.2 5.2l1.2-1.7 3.3 1.3v2.4a1.8 1.8 0 0 1-2 1.8A15.2 15.2 0 0 1 4.4 5.8a1.8 1.8 0 0 1 1.8-2Z"/>',
    ];
@endphp

<svg class="lp-ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    {!! $jalur[$nama] ?? '' !!}
</svg>