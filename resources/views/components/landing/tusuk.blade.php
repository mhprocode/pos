{{--
    Tusuk panggang: ilustrasi SVG murni, tanpa berkas gambar.

    Alasannya ukuran: satu PNG 40 KB untuk gambar dekoratif lebih besar dari
    seluruh CSS halaman ini, dan tetap pecah di layar retina. Yang lebih
    penting, bentuknya bisa ikut warna merek dan tetap tajam di zoom apa pun.

    Gaya gambar sengaja datar — potongan daging, bawang, bara — supaya
    cocok dengan huruf yang juga datar. Semua warnanya dibuat untuk latar
    putih: piring bara memakai krem hangat, bukan glow oranye gelap, dan
    potongan bawang diberi garis tipis supaya tidak lenyap di atas putih.

    Dipakai sekali di hero, jadi id di dalam <defs> tidak perlu di-prefix
    ulang per pemakaian.
--}}
<svg class="lp-tusuk" viewBox="0 0 360 460" aria-hidden="true" focusable="false">
    <defs>
        <radialGradient id="lp-bara" cx="50%" cy="46%" r="52%">
            <stop offset="0%" stop-color="#fde4c7" stop-opacity=".95"/>
            <stop offset="58%" stop-color="#fdf0e0" stop-opacity=".7"/>
            <stop offset="100%" stop-color="#fdf6ec" stop-opacity="0"/>
        </radialGradient>
        <linearGradient id="lp-daging" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#c4702f"/>
            <stop offset="100%" stop-color="#8c4119"/>
        </linearGradient>
        <linearGradient id="lp-bawang" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#f7ecd4"/>
            <stop offset="100%" stop-color="#dcc59a"/>
        </linearGradient>
        <linearGradient id="lp-bambu" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stop-color="#b98d55"/>
            <stop offset="45%" stop-color="#e7c894"/>
            <stop offset="100%" stop-color="#a87e49"/>
        </linearGradient>
    </defs>

    <circle cx="180" cy="224" r="196" fill="url(#lp-bara)"/>

    {{-- Bara kecil yang beterisan di sekitar tusuk. --}}
    <g fill="#f59e0b">
        <circle cx="66" cy="150" r="3" opacity=".5"/>
        <circle cx="292" cy="118" r="2.4" opacity=".4"/>
        <circle cx="48" cy="284" r="2.6" opacity=".35"/>
        <circle cx="308" cy="322" r="3.2" opacity=".45"/>
        <circle cx="86" cy="372" r="2.2" opacity=".3"/>
    </g>

    {{-- Tauv bambu. --}}
    <rect x="171" y="22" width="18" height="424" rx="9" fill="url(#lp-bambu)"/>
    <rect x="161" y="6" width="38" height="26" rx="13" fill="#e2bd86"/>

    {{-- Potongan: daging, bawang, daging, bawang, daging. Bawang diberi
         garis tepi karena bagian atasnya nyaris sama dengan latar putih. --}}
    <g>
        <rect x="102" y="70" width="156" height="60" rx="18" fill="url(#lp-daging)"/>
        <rect x="102" y="148" width="156" height="60" rx="18" fill="url(#lp-bawang)" stroke="#c9a86f" stroke-width="1.5"/>
        <rect x="102" y="226" width="156" height="60" rx="18" fill="url(#lp-daging)"/>
        <rect x="102" y="304" width="156" height="60" rx="18" fill="url(#lp-bawang)" stroke="#c9a86f" stroke-width="1.5"/>
        <rect x="102" y="382" width="156" height="60" rx="18" fill="url(#lp-daging)"/>
    </g>

    {{-- Tanda panggang: diagonal gelap, dua per potongan daging. --}}
    <g stroke="#5f2a10" stroke-opacity=".45" stroke-width="10" stroke-linecap="round">
        <path d="M126 80 L164 122"/>
        <path d="M186 80 L224 122"/>
        <path d="M126 236 L164 278"/>
        <path d="M186 236 L224 278"/>
        <path d="M126 392 L164 434"/>
        <path d="M186 392 L224 434"/>
    </g>

    {{-- Lapis bawang: dua garis horizontal, bukan lingkaran penuh. --}}
    <g fill="none" stroke="#a98450" stroke-opacity=".7" stroke-width="4" stroke-linecap="round">
        <path d="M124 178 h132"/>
        <path d="M140 192 h100"/>
        <path d="M124 334 h132"/>
        <path d="M140 348 h100"/>
    </g>

    {{-- Wijen. --}}
    <g fill="#f6e3bd" opacity=".9">
        <ellipse cx="140" cy="96" rx="5" ry="3.2" transform="rotate(-18 140 96)"/>
        <ellipse cx="204" cy="104" rx="5" ry="3.2" transform="rotate(14 204 104)"/>
        <ellipse cx="168" cy="250" rx="5" ry="3.2" transform="rotate(-8 168 250)"/>
        <ellipse cx="226" cy="262" rx="5" ry="3.2" transform="rotate(22 226 262)"/>
        <ellipse cx="152" cy="404" rx="5" ry="3.2" transform="rotate(-14 152 404)"/>
        <ellipse cx="212" cy="418" rx="5" ry="3.2" transform="rotate(10 212 418)"/>
    </g>

    {{-- Cahaya tipis di tepi atas potongan daging. --}}
    <g fill="#fff" opacity=".22">
        <rect x="120" y="80" width="120" height="8" rx="4"/>
        <rect x="120" y="236" width="120" height="8" rx="4"/>
        <rect x="120" y="392" width="120" height="8" rx="4"/>
    </g>
</svg>