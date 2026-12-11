@props([
    'label' => 'Filter',
])

{{--
    Baris filter. SENGAJA bukan <form method=GET> yang submit: filter di sini
    hanya sailed oleh initServerTable lewat AJAX, jadi memuat ulang seluruh
    halaman hanya akan membuang pekerjaan yang sudah berjalan di kasir.
    Select/date di dalamnya tetap punya `name` supaya urutan parameter di URL
    tetap bisa dibaca manusia saat halaman di-bookmark.
--}}
<div class="pos-filters" role="group" aria-label="{{ $label }}">
    {{ $slot }}
</div>