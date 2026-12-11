@props([
    'nilai' => 0,
    'ringkas' => false,   // true = "Rp 1,5 jt" untuk kolom sempit
    'tone' => null,       // null = otomatis dari tanda; positif | negatif | netral | redup | tebal
    'tebal' => false,
])

@php
    $n = (float) ($nilai ?? 0);

    /*
     * Selalu lewat Angka::rupiahTanda() supaya angka negatif ditulis
     * "-Rp 15.000" dan TIDAK PERNAH "Rp -15.000" (dua tanda yang saling
     * meniadakan di mata pembaca) maupun "-Rp -15.000" (tanda ganda yang
     * muncul saat view menempel "-Rp " di depan nilai yang sudah negatif —
     * itulah yang dulu tampil di tabel Laba/Rugi).
     */
    $teks = $ringkas ? \App\Support\Angka::rupiahRingkas($n) : \App\Support\Angka::rupiahTanda($n);

    $nada = $tone ?? match (true) {
        $n < 0 => 'negatif',
        $n > 0 => 'netral',
        default => 'redup',
    };

    /*
     * Kelasnya ditulis lengkap (bukan dirakit dari variabel) supaya
     * audit-css-usage.mjs benar-benar melihatnya dipakai. Kalau dirakit,
     * .is-negatif/.is-netral/.is-tebal terbaca sebagai "0 usage, aman dibuang"
     * dan suatu hari ada yang benar-benar menghapusnya.
     */
    $kelas = match (true) {
        $tebal && $nada === 'negatif' => 'pos-money is-negatif is-tebal',
        $tebal && $nada === 'positif' => 'pos-money is-positif is-tebal',
        $tebal && $nada === 'redup' => 'pos-money is-redup is-tebal',
        $tebal && $nada === 'netral' => 'pos-money is-netral is-tebal',
        $tebal => 'pos-money is-tebal',
        $nada === 'negatif' => 'pos-money is-negatif',
        $nada === 'positif' => 'pos-money is-positif',
        $nada === 'redup' => 'pos-money is-redup',
        default => 'pos-money is-netral',
    };
@endphp

<span {{ $attributes->merge(['class' => $kelas]) }} data-nilai="{{ $n }}">{{ $teks }}</span>
