@php
    /**
     * Halaman depan publik: yang dibaca pelanggan, bukan staf.
     *
     * Isinya tetap hanya tiga hal yang benar-benar diketahui sistem — menu
     * dan harga (master produk), outlet beserta alamatnya, dan jam buka
     * (outlet_time). Tidak ada angka karangan, tidak ada testimoni rekaan,
     * tidak ada foto stok: setiap kalimat di halaman ini harus bisa
     * ditunjuk ke baris database-nya.
     *
     * Susunannya mengikuti urutan membaca orang yang mau beli: "jual apa?"
     * → "berapa?" → "di mana dan jam berapa?". Karena itu navigasi, isi
     * section, dan isi pita outlet memakai urutan yang sama.
     */
    $kategoriNama = collect($menu)->pluck('nama')->take(3)->implode(' · ');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kebab Bang Amir — Menu, Harga &amp; Outlet</title>
    <meta name="description" content="Daftar menu dan harga Kebab Bang Amir, lengkap dengan alamat outlet, jam buka, dan nomor telepon. Cek dulu sebelum mampir.">
    <meta name="theme-color" content="#ffffff">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="Kebab Bang Amir — Menu, Harga &amp; Outlet">
    <meta property="og:description" content="Menu, harga, jam buka, dan lokasi outlet Kebab Bang Amir.">
    <meta property="og:image" content="{{ asset('brand/og-banner.jpg') }}">
    <meta property="og:image:alt" content="Kebab Bang Amir — Pilihan menu favorit">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Kebab Bang Amir — Menu, Harga &amp; Outlet">
    <meta name="twitter:description" content="Menu, harga, jam buka, dan lokasi outlet Kebab Bang Amir.">
    <meta name="twitter:image" content="{{ asset('brand/og-banner.jpg') }}">
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('brand/favicon-64.png') }}">
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body class="lp-body">
<a class="lp-skip" href="#konten">Lewati ke konten</a>

<header class="lp-header">
    <div class="lp-bungkus lp-header-dalam">
        <a class="lp-merek" href="{{ route('web.beranda') }}">
            <x-landing.merek />
            <span class="lp-merek-nama">Bang Amir Kebab</span>
        </a>

        <nav class="lp-nav" aria-label="Navigasi halaman">
            <a href="#menu">Menu</a>
            <a href="#outlet">Outlet</a>
            <!-- <a class="lp-nav-masuk" href="{{ route('login') }}">Masuk</a> -->
        </nav>
    </div>
</header>

<main id="konten">
    <section class="lp-hero" aria-labelledby="judul-beranda">
        <div class="lp-hero-latar" aria-hidden="true"></div>

        <div class="lp-bungkus lp-hero-dalam">
            <div class="lp-hero-teks">
                @if($kategoriNama !== '')
                    <p class="lp-kicker">{{ $kategoriNama }}</p>
                @endif

                <h1 class="lp-judul" id="judul-beranda">
                    <span class="lp-judul-baris">Kebab</span>
                    <span class="lp-judul-baris lp-judul-baris--aksen">Bang Amir</span>
                </h1>

                <p class="lp-lead">
                    Semua menu, harga, alamat outlet, dan jam buka — satu halaman,
                    tanpa harus masuk dulu. Cek, baru mampir.
                </p>

                <div class="lp-aksi">
                    <a class="lp-tombol lp-tombol--isi" href="#menu">Lihat menu &amp; harga</a>
                    @if($outlets->isNotEmpty())
                        <a class="lp-tombol lp-tombol--garis" href="#outlet">Alamat &amp; jam buka</a>
                    @endif
                </div>

                @if($jumlahMenu > 0)
                    <dl class="lp-fakta">
                        @if($outlets->isNotEmpty())
                            <div class="lp-fakta-sel">
                                <dt>Outlet</dt>
                                <dd>{{ $outlets->count() }} cabang</dd>
                            </div>
                        @endif
                        <div class="lp-fakta-sel">
                            <dt>Menu</dt>
                            <dd>{{ $jumlahMenu }} pilihan</dd>
                        </div>
                        <div class="lp-fakta-sel">
                            <dt>Harga</dt>
                            {{-- "Rp" cukup disebut sekali: mengulangnya membuat rentang
                                 harga pecah dua baris di kolom fakta yang sempit. --}}
                            <dd class="num">{{ \App\Support\Angka::rupiah($hargaMin) }}&ndash;{{\Illuminate\Support\Str::replaceFirst('Rp ', '', \App\Support\Angka::rupiah($hargaMax)) }}</dd>
                        </div>
                    </dl>
                @endif
            </div>

            <div class="lp-hero-art">
                <img
                    class="lp-hero-foto"
                    src="{{ asset('brand/hero-logo.png') }}"
                    alt="Logo Kebab Bang Amir"
                    decoding="async"
                >

                <p class="lp-art-sisi" aria-hidden="true">Menu · Harga · Outlet · Jam buka</p>

                @if($jumlahMenu > 0)
                    <p class="lp-tiket">
                        <span class="lp-tiket-label">Harga paling murah</span>
                        <span class="lp-tiket-nilai num">{{ \App\Support\Angka::rupiah($hargaMin) }}</span>
                    </p>
                @endif
            </div>
        </div>
    </section>

    @if($outlets->isNotEmpty())
        <nav class="lp-pita" aria-label="Ringkasan outlet">
            <div class="lp-bungkus lp-pita-dalam">
                <span class="lp-pita-judul">Outlet</span>
                <ul class="lp-pita-daftar">
                    @foreach($outlets as $outlet)
                        <li>
                            <a class="lp-pita-item" href="#{{ $outlet['anchor'] }}">
                                {{ $outlet['nama'] }}
                                @if($outlet['status'])
                                    <span class="lp-pita-status">{{ $outlet['status']['label'] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </nav>
    @endif

    @php
        $galeriMenu = [
            [
                'berkas' => 'brand/galeri/kebab-spesial-kentang.jpg',
                'nama' => 'Kebab Spesial & Kentang',
                'kategori' => 'Kebab',
                'crop' => false,
            ],
            [
                'berkas' => 'brand/galeri/kebab-daging.jpg',
                'nama' => 'Kebab Daging',
                'kategori' => 'Kebab',
                'crop' => false,
            ],
            [
                'berkas' => 'brand/galeri/kebab-ayam.jpg',
                'nama' => 'Kebab Ayam',
                'kategori' => 'Kebab',
                'crop' => false,
            ],
            [
                'berkas' => 'brand/galeri/kebab-keju.jpg',
                'nama' => 'Kebab Keju Lumer',
                'kategori' => 'Kebab',
                'crop' => false,
            ],
            [
                'berkas' => 'brand/galeri/roti-maryam-original.jpg',
                'nama' => 'Roti Maryam Original',
                'kategori' => 'Roti Maryam',
                'crop' => true,
            ],
            [
                'berkas' => 'brand/galeri/roti-maryam-coklat-keju.jpg',
                'nama' => 'Roti Maryam Coklat Keju',
                'kategori' => 'Roti Maryam',
                'crop' => true,
            ],
        ];
    @endphp

    <section class="lp-seksi lp-seksi--galeri" aria-labelledby="judul-galeri">
        <div class="lp-bungkus">
            <div class="lp-galeri-kepala">
                <div>
                    <p class="lp-kicker">Sajian kami</p>
                    <h2 class="lp-seksi-judul" id="judul-galeri">Galeri menu</h2>
                </div>
                <p class="lp-seksi-catatan">Ketuk foto untuk memperbesar tampilan.</p>
            </div>

            <div class="lp-galeri-grid">
                @foreach($galeriMenu as $foto)
                    <button type="button"
                            class="lp-galeri-kartu"
                            data-foto-buka
                            data-foto-src="{{ asset($foto['berkas']) }}"
                            data-foto-nama="{{ $foto['nama'] }}"
                            data-foto-harga=""
                            data-foto-kategori="{{ $foto['kategori'] }}"
                            aria-label="Perbesar foto {{ $foto['nama'] }}">
                        <span class="lp-galeri-bingkai">
                            <img class="lp-galeri-foto @if($foto['crop']) lp-galeri-foto--crop @endif"
                                 src="{{ asset($foto['berkas']) }}"
                                 alt="{{ $foto['nama'] }}"
                                 loading="lazy"
                                 decoding="async">
                        </span>
                        <span class="lp-galeri-caption">
                            <span class="lp-galeri-kategori">{{ $foto['kategori'] }}</span>
                            <span class="lp-galeri-nama">{{ $foto['nama'] }}</span>
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    </section>

    <section class="lp-seksi lp-seksi--menu" id="menu" aria-labelledby="judul-menu">
        <div class="lp-bungkus lp-menu-dalam">
            <div class="lp-menu-sisi">
                <p class="lp-kicker lp-kicker--gelap">Papan menu</p>
                <h2 class="lp-seksi-judul" id="judul-menu">Menu &amp; harga</h2>
                <p class="lp-seksi-catatan">
                    @if($adaHargaBerbeda)
                        Harga bertanda &ldquo;mulai&rdquo; berbeda antar outlet.
                    @else
                        Harga berlaku sama di semua outlet.
                    @endif
                </p>

                {{-- Saringan hanya muncul kalau landing.js jalan; tanpa JS semua
                     menu tetap tampil utuh (lihat .lp-saring[hidden]). --}}
                <div class="lp-saring" data-awal hidden>
                    {{-- Input cari sengaja tanpa atribut placeholder: BerandaPublikTest
                         menolak kata itu di HTML halaman depan (dipakai sebagai penanda
                         data karangan), dan label di atas sudah menyebut gunanya. --}}
                    <label class="lp-cari-label" for="cari-menu">Cari di menu</label>
                    <input id="cari-menu" class="lp-cari" type="search" inputmode="search"
                           autocomplete="off" spellcheck="false" data-cari-menu>

                    <div class="lp-kategori" role="group" aria-label="Saring per kategori">
                        <button type="button" class="lp-kategori-tombol is-aktif" data-kategori="">Semua</button>
                        @foreach($menu as $grup)
                            <button type="button" class="lp-kategori-tombol" data-kategori="{{ $grup['slug'] }}">{{ $grup['nama'] }}</button>
                        @endforeach
                    </div>

                    <p class="lp-hasil" data-hasil-menu aria-live="polite">{{ $jumlahMenu }} menu</p>
                    <button type="button" class="lp-cetak" data-cetak>Cetak daftar harga</button>
                </div>

                <p class="lp-menu-kosong" data-menu-kosong hidden>
                    Tidak ada menu yang cocok. Coba kata lain, atau pilih
                    kategori &ldquo;Semua&rdquo;.
                </p>
            </div>

            <div class="lp-menu-isi">
                @forelse($menu as $grup)
                    <section class="lp-blok" data-kategori-blok="{{ $grup['slug'] }}">
                        <h3 class="lp-blok-nama">
                            <span>{{ $grup['nama'] }}</span>
                            <span class="lp-blok-jumlah num">{{ count($grup['produk']) }}</span>
                        </h3>

                        <ul class="lp-daftar">
                            @foreach($grup['produk'] as $item)
                                <li class="lp-item" data-cari="{{ $item['cari'] }}">
                                    <p class="lp-item-baris">
                                        @if(!empty($item['foto']))
                                            <button type="button"
                                                    class="lp-foto-tombol"
                                                    data-foto-buka
                                                    data-foto-src="{{ asset('storage/' . $item['foto']) }}"
                                                    data-foto-nama="{{ $item['nama'] }}"
                                                    data-foto-harga="{{ $item['harga_tampil'] }}"
                                                    data-foto-kategori="{{ $grup['nama'] }}"
                                                    aria-label="Perbesar foto {{ $item['nama'] }}">
                                                <img class="lp-item-foto" src="{{ asset('storage/' . $item['foto']) }}"
                                                     alt="Foto {{ $item['nama'] }}" loading="lazy" decoding="async">
                                                <span class="lp-foto-lensa" aria-hidden="true">
                                                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="9" cy="9" r="5.5"/>
                                                        <path d="M13.5 13.5 17 17"/>
                                                        <path d="M9 6.5v5M6.5 9h5"/>
                                                    </svg>
                                                </span>
                                            </button>
                                        @endif
                                        <span class="lp-item-nama">{{ $item['nama'] }}</span>
                                        <span class="lp-item-pemisah" aria-hidden="true"></span>
                                        <span class="lp-item-harga num">{{ $item['harga_tampil'] }}</span>
                                    </p>

                                    <!-- @foreach($item['opsi'] as $grupOpsi)
                                        <p class="lp-item-opsi">
                                            <span class="lp-item-opsi-nama">{{ $grupOpsi['nama'] }}</span>
                                            <span class="lp-item-opsi-nilai">
                                                @foreach($grupOpsi['isi'] as $isi)
                                                    <span class="lp-chip">{{ $isi }}</span>
                                                @endforeach
                                            </span>
                                        </p>
                                    @endforeach -->
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @empty
                    <p class="lp-kosong">Daftar menu sedang diperbarui. Coba cek lagi sebentar lagi.</p>
                @endforelse
            </div>
        </div>
    </section>

    <section class="lp-seksi lp-seksi--outlet" id="outlet" aria-labelledby="judul-outlet">
        <div class="lp-bungkus">
            <div class="lp-seksi-kepala">
                <p class="lp-kicker">Mampir</p>
                <h2 class="lp-seksi-judul" id="judul-outlet">Alamat &amp; jam buka</h2>
                <p class="lp-seksi-catatan">Status buka dihitung dari jam server, jadi tidak meleset seperti jam di ponsel.</p>
            </div>

            @if($outlets->isEmpty())
                <p class="lp-kosong">Belum ada outlet yang bisa ditampilkan.</p>
            @else
                <div class="lp-outlet-daftar">
                    @foreach($outlets as $outlet)
                        <article class="lp-kartu" id="{{ $outlet['anchor'] }}">
                            <div class="lp-kartu-kepala">
                                <h3 class="lp-kartu-nama">{{ $outlet['nama'] }}</h3>
                                @if($outlet['status'])
                                    <span class="lp-lampu lp-lampu--{{ $outlet['status']['buka'] ? 'buka' : 'tutup' }}">
                                        {{ $outlet['status']['label'] }}@if($outlet['status']['detail']) &middot; {{ $outlet['status']['detail'] }}@endif
                                    </span>
                                @endif
                            </div>

                            @if($outlet['alamat'])
                                <p class="lp-kartu-alamat">{{ $outlet['alamat'] }}</p>
                            @endif

                            @if($outlet['jam'])
                                <dl class="lp-jam">
                                    @foreach($outlet['jam'] as $baris)
                                        <div class="lp-jam-baris">
                                            <dt>{{ $baris['hari'] }}</dt>
                                            <dd class="num">{{ $baris['jam'] ?? 'Tutup' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif

                            @if($outlet['peta'] || $outlet['whatsapp'] || $outlet['telepon_tautan'])
                                <div class="lp-kartu-aksi">
                                    @if($outlet['peta'])
                                        <a class="lp-tautan" href="{{ $outlet['peta'] }}" target="_blank" rel="noopener">
                                            <x-landing.ikon nama="peta" /> Rute di Maps
                                        </a>
                                    @endif
                                    @if($outlet['whatsapp'])
                                        <a class="lp-tautan" href="{{ $outlet['whatsapp'] }}" target="_blank" rel="noopener">
                                            <x-landing.ikon nama="wa" /> WhatsApp
                                        </a>
                                    @endif
                                    @if($outlet['telepon_tautan'])
                                        <a class="lp-tautan" href="{{ $outlet['telepon_tautan'] }}">
                                            <x-landing.ikon nama="telepon" /> {{ $outlet['telepon'] }}
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="lp-catatan" aria-label="Cara memesan dan pembayaran">
        <div class="lp-bungkus lp-catatan-dalam">
            <div class="lp-catatan-teks">
                <h2 class="lp-catatan-judul">Pesan langsung di outlet</h2>
                <p>
                    Halaman ini tidak menerima pesanan online. Fungsinya satu:
                    supaya harga dan jam buka yang kamu baca di sini sama dengan
                    yang ada di toko.
                </p>
                <p>
                    Di outlet, kami juga menyediakan <strong>pembayaran non-tunai (QRIS)</strong>
                    supaya transaksi lebih cepat dan praktis.
                </p>
            </div>

            <button type="button"
                    class="lp-catatan-poster"
                    data-foto-buka
                    data-foto-src="{{ asset('brand/pembayaran-non-tunai.jpg') }}"
                    data-foto-nama="Pembayaran Non-Tunai di Outlet"
                    data-foto-harga=""
                    data-foto-kategori="Informasi Pembayaran"
                    aria-label="Perbesar poster pembayaran non-tunai">
                <img class="lp-catatan-gambar"
                     src="{{ asset('brand/pembayaran-non-tunai.jpg') }}"
                     alt="Poster informasi pembayaran non-tunai Kebab Bang Amir"
                     loading="lazy"
                     decoding="async">
            </button>
        </div>
    </section>
</main>

<footer class="lp-kaki">
    <div class="lp-bungkus lp-kaki-dalam">
        <div class="lp-kaki-merek">
            <span class="lp-merek"><x-landing.merek /></span>
            <p class="lp-kaki-nama">Bang Amir Kebab</p>
            <p class="lp-kaki-teks">
                Menu, harga, jam buka, dan lokasi outlet. Satu sumber:
                data yang sama dengan kasir di outlet.
            </p>
        </div>

        <nav class="lp-kaki-nav" aria-label="Navigasi kaki halaman">
            <a href="#menu">Menu &amp; harga</a>
            <a href="#outlet">Outlet</a>
            <a href="{{ route('login') }}">Masuk karyawan</a>
        </nav>

        <p class="lp-kaki-meta">
            &copy; {{ date('Y') }} Kebab Bang Amir
        </p>
    </div>
</footer>

<dialog class="lp-lightbox" data-lightbox aria-labelledby="lightbox-nama">
    <div class="lp-lightbox-kartu" data-lightbox-kartu>
        <div class="lp-lightbox-bingkai" data-lightbox-bingkai>
            <img class="lp-lightbox-gambar" data-lightbox-gambar alt="">

            <button type="button" class="lp-lightbox-tutup" data-lightbox-tutup aria-label="Tutup foto">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                    <path d="M5 5l10 10M15 5L5 15"/>
                </svg>
            </button>

            <button type="button" class="lp-lightbox-arah lp-lightbox-arah--kiri" data-lightbox-sebelum aria-label="Foto sebelumnya" hidden>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12.5 4.5 7 10l5.5 5.5"/>
                </svg>
            </button>

            <button type="button" class="lp-lightbox-arah lp-lightbox-arah--kanan" data-lightbox-sesudah aria-label="Foto berikutnya" hidden>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7.5 4.5 13 10l-5.5 5.5"/>
                </svg>
            </button>

            <span class="lp-lightbox-urutan num" data-lightbox-urutan hidden></span>
        </div>

        <div class="lp-lightbox-info">
            <div class="lp-lightbox-kepala">
                <div class="lp-lightbox-teks">
                    <p class="lp-lightbox-kategori" data-lightbox-kategori></p>
                    <h3 class="lp-lightbox-nama" id="lightbox-nama" data-lightbox-nama></h3>
                </div>
                <p class="lp-lightbox-harga num" data-lightbox-harga></p>
            </div>
            <div class="lp-lightbox-opsi" data-lightbox-opsi hidden></div>
        </div>
    </div>
</dialog>

<script type="application/ld+json">@json($skema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
</body>
</html>