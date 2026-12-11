@props([
    'id',
    'title',
    'subtitle' => null,
    'size' => null,            // 'pos-modal-lg' | 'pos-modal-xl'
    'closeLabel' => 'Tutup dialog',
    /**
     * Kalau diisi, komponen membungkus body + footer dengan <form> sendiri.
     * Ini bukan sekadarenian: slot footer HANYA boleh jadi saudara slot body —
     * slot yang dinestkan di dalam slot lain tidak pernah sampai ke komponen,
     * sehingga tombol "Simpan" berakhir hidup di luar <form> dan kliknya
     * melakukan apa saja kecuali mengirim.
     */
    'action' => null,
    'method' => 'POST',
    'enctype' => null,
    'validate' => false,
    /** Atribut tambahan pada elemen .pos-modal (mis. data-outlet-sync). */
    'attributes' => new \Illuminate\View\ComponentAttributeBag(),
])

@php
    // Form HTML hanya mengenal GET dan POST. PUT/PATCH/DELETE disamarkan lewat
    // field _method, jadi dari method asli kita butuh dua nilai: yang ditulis
    // ke atribut method, dan yang jadi nilai field _method.
    //
    // PENTING: $perluPut dihitung dari $method ASLI. Sebelumnya dihitung dari
    // $metode yang sudah dinormalkan ke GET/POST — sehingga selalu false dan
    // prop method="PUT" tidak pernah menghasilkan field _method sama sekali.
    $metodeAsli = strtoupper($method);
    $metode = $metodeAsli === 'GET' ? 'GET' : 'POST';
    $perluPut = ! in_array($metodeAsli, ['GET', 'POST'], true);
@endphp

<div id="{{ $id }}" class="pos-modal {{ $size }}" aria-hidden="true" role="dialog"
     aria-modal="true" aria-labelledby="{{ $id }}-judul" {{ $attributes }}>
    <div class="pos-modal-panel">
        <div class="pos-modal-head">
            <div class="min-w-0">
                <h2 id="{{ $id }}-judul" class="pos-modal-title">{{ $title }}</h2>
                @if($subtitle)
                    <p class="pos-modal-sub">{{ $subtitle }}</p>
                @endif
            </div>
            <button type="button" class="pos-modal-close" data-modal-close aria-label="{{ $closeLabel }}">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        {{--
            Dua hal yang TIDAK boleh bergantung pada ada-tidaknya :action.

            1. Token CSRF. Modal tanpa :action tetap menghasilkan <form>
               (slot body/footer butuh induknya), dan form tanpa token
               ditolak server dengan 419. Pola ini dipakai modal yang
               action-nya dirakit JS dari baris tabel, mis. "Tambah Pilihan
               Opsi" per grup varian.

            2. Spoofing method. Dulu `@csrf` dan `@method` diletakkan pada
               cabang yang saling meniadakan (`if POST ... elseif perluPut`).
               Akibatnya modal dengan method="PUT" DAN :action merender form
               ber-method POST tanpa field _method — reqallah yang terkirim
               ke route PUT dan jawabannya 405. Yang benar: form HTML hanya
               mengenal GET/POST, jadi kedua field itu muncul BERSAMAAN.

            Atribut `method` sendiri SELALU ditulis, meski `:action` kosong.
            Tanpa itu, <form> tanpa atribut method submitting ke GET — dan
            isiannya ikut jadi query string di address bar.
        --}}
        <form @if($action) action="{{ $action }}" @endif method="{{ $metode }}"
              @if($enctype) enctype="{{ $enctype }}" @endif
              @if($validate) data-validate @endif>
            @if($metode !== 'GET')
                @csrf
            @endif
            @if($perluPut)
                @method($metodeAsli)
            @endif

            @if(isset($body))
                <div class="pos-modal-body">{{ $body }}</div>
            @elseif(isset($slot) && trim($slot) !== '')
                <div class="pos-modal-body">{{ $slot }}</div>
            @endif

            @isset($footer)
                <div class="pos-modal-foot">{{ $footer }}</div>
            @endisset
        </form>
    </div>
</div>