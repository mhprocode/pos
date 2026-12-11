/*
 * Satu-satunya modul format di sisi klien (audit UI U-10, U-11).
 *
 * formatRupiah() HARUS menghasilkan string yang sama dengan App\Support\Angka::rupiah()
 * di PHP: "Rp 1.500.000", "-Rp 1.500.000", dan pecahan hanya bila memang ada
 * ("Rp 1.000.000,5" -> "Rp 1.000.000,50"). window.rupiah (datatables-server.js) adalah
 * alias fungsi ini — jangan menulis "Rp " + window.rupiah(...).
 */
const FMT_BULAT = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const FMT_PECAHAN = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatRupiah(amount, withPrefix = true) {
    const num = typeof amount === 'number' ? amount : parseFloat(amount);
    if (!Number.isFinite(num)) return withPrefix ? 'Rp 0' : '0';
    const isNegative = num < 0;
    // Dibulatkan ke 2 desimal DULU, baru diputuskan perlu desimal atau tidak —
    // persis seperti App\Support\Angka::uang() di PHP. Versi lama memakai
    // `abs % 1 >= 0.005` sehingga 12.500,005 tampil berbeda di JS dan PHP.
    const abs = Math.round(Math.abs(num) * 100) / 100;
    const hasFraction = abs % 1 !== 0;
    const absVal = hasFraction ? FMT_PECAHAN.format(abs) : FMT_BULAT.format(abs);
    if (!withPrefix) return isNegative ? `-${absVal}` : absVal;
    return isNegative ? `-Rp ${absVal}` : `Rp ${absVal}`;
}

export function parseRupiah(str) {
    if (str == null) return 0;
    const clean = String(str).replace(/[^0-9\-]/g, '');
    const num = parseFloat(clean);
    return isNaN(num) ? 0 : num;
}

/**
 * Parse nominal yang diketik orang, mengikuti aturan yang PERSIS sama dengan
 * App\Http\Controllers\Controller::cleanNumber() di PHP.
 *
 * parseFloat() tidak bisa dipakai untuk ini: `parseFloat("50.000")` = 50,
 * bukan 50000. Di POS itu berarti kasir yang mengetik "50.000" untuk pesanan
 * Rp 15.000 melihat kembalian -Rp 14.950 dan tombol Bayar mati, tanpa
 * penjelasan apa pun.
 *
 * Aturannya: pemisah terakhir dengan 1-2 angka difotnya dianggap desimal
 * ("1500,50" = 1500.5), selain itu semua pemisah dianggap pemisah ribuan
 * ("50.000" = 50000).
 */
export function parseNominal(str) {
    if (str === null || str === undefined) return null;
    if (typeof str === 'number') return Number.isFinite(str) ? str : null;

    let teks = String(str).trim();
    if (!teks) return null;

    // "Rp"/"IDR", spasi, dan pemisah ribuan di dalam teks tidak pernah berarti
    // apa-apa. Huruf lain ikut dibuang supaya "seratus ribu" jadi null, bukan
    // angka diam-diam.
    teks = teks.replace(/[^0-9.,+-]/g, '');

    // Tanpa digit, teksnya bukan nominal sama sekali. Number("") bernilai 0,
    // jadi tanpa penjaga ini "." dan "," diam-diam jadi nol — PHP mengembalikan
    // string aslinya supaya aturan `numeric` menolaknya.
    if (!/\d/.test(teks)) return null;

    let tanda = '';
    const denganTanda = teks.match(/^([+-])([\s\S]*)$/);
    if (denganTanda) {
        tanda = denganTanda[1] === '-' ? '-' : '';
        teks = denganTanda[2];
    }

    const desimal = teks.match(/^([\s\S]*)[.,](\d{1,2})$/);
    if (desimal) {
        teks = desimal[1].replace(/[.,]/g, '') + '.' + desimal[2];
    } else {
        teks = teks.replace(/[.,]/g, '');
    }

    const angka = Number(tanda + teks);
    return Number.isFinite(angka) ? angka : null;
}

export function formatRupiahInput(input) {
    if (!input) return;
    const rawVal = String(input.value || '').replace(/[^0-9]/g, '');
    if (!rawVal) {
        input.value = '';
        return;
    }
    const num = parseInt(rawVal, 10);
    input.value = isNaN(num) ? '' : num.toLocaleString('id-ID');
}

// Dipatok ke zona aplikasi (re-audit 4 R4-2): tanpa timeZone, peramban staf di
// luar zona itu menggeser jam hingga beberapa jam dan halaman berselisih dengan
// tanggal yang dirender PHP (Angka::tanggal). Zona & offset dibaca dari atribut
// <html data-tz data-tz-offset> yang dirender layout dari App\Support\ZonaWaktu
// (config app.timezone; re-audit ronde 2 Q2-5), dengan cadangan WIB bila atribut
// tidak ada (mis. uji Node tanpa DOM) atau tidak sah.
const ZONA_CADANGAN = 'Asia/Jakarta';
const OFFSET_CADANGAN = '+07:00';

function atributHtml(nama) {
    try {
        return globalThis.document?.documentElement?.getAttribute(nama) || '';
    } catch {
        return '';
    }
}

function zonaSah(zona) {
    if (!zona) return false;
    try {
        new Intl.DateTimeFormat('id-ID', { timeZone: zona });
        return true;
    } catch {
        return false;
    }
}

function zonaAplikasi() {
    const zona = atributHtml('data-tz');
    return zonaSah(zona) ? zona : ZONA_CADANGAN;
}

function offsetAplikasi() {
    const offset = atributHtml('data-tz-offset');
    return /^[+-]\d{2}:\d{2}$/.test(offset) ? offset : OFFSET_CADANGAN;
}

function opsiTanggal(format) {
    const timeZone = zonaAplikasi();
    const opsi = {
        pendek: { day: 'numeric', month: 'short', year: 'numeric', timeZone },
        panjang: { day: 'numeric', month: 'long', year: 'numeric', timeZone },
        waktu: { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone },
    };
    return opsi[format] || opsi.pendek;
}

/**
 * Tanggal berbahasa Indonesia; padanan App\Support\Angka::tanggal().
 * Menerima Date, ISO string, atau "Y-m-d H:i:s" dari MySQL. String tanpa
 * offset adalah waktu dinding server (zona aplikasi), jadi diberi offset
 * aplikasi — bukan dibaca sebagai waktu lokal peramban.
 */
export function formatTanggal(value, format = 'pendek') {
    if (value == null || value === '') return '';
    let d;
    if (value instanceof Date) {
        d = value;
    } else {
        let s = String(value).trim();
        if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/.test(s)) {
            s = s.replace(' ', 'T') + offsetAplikasi();
        } else if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
            s += 'T00:00:00' + offsetAplikasi();
        }
        d = new Date(s);
    }
    if (Number.isNaN(d.getTime())) return String(value);
    return d.toLocaleString('id-ID', opsiTanggal(format));
}

export function debounce(fn, wait = 100) {
    let timeoutId;
    return function (...args) {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => fn.apply(this, args), wait);
    };
}

export function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function beritahu(type, title, text) {
    if (typeof window.createToast === 'function') {
        window.createToast(type, title, text, type === 'success' ? 2500 : undefined);
    }
}

function fallbackCopy(text, label = 'Teks') {
    const el = document.createElement('textarea');
    el.value = text;
    el.setAttribute('readonly', '');
    el.style.position = 'absolute';
    el.style.left = '-9999px';
    document.body.appendChild(el);
    el.select();
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }
    document.body.removeChild(el);
    if (ok) {
        beritahu('success', `${label} disalin`, text);
    } else {
        beritahu('error', 'Gagal menyalin', `Salin ${label.toLowerCase()} secara manual: ${text}`);
    }
    return ok;
}

export function copyToClipboard(text, label = 'Teks') {
    if (!text) return Promise.resolve(false);
    const cleanText = String(text).trim();
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(cleanText).then(() => {
            beritahu('success', `${label} disalin`, cleanText);
            return true;
        }).catch(() => fallbackCopy(cleanText, label));
    }
    return Promise.resolve(fallbackCopy(cleanText, label));
}

/**
 * Tombol salin (<x-copy-text>): `<button data-copy="123" data-copy-label="Nomor VA">`.
 * Satu penyimak untuk seluruh dokumen, jadi baris DataTables yang dirender
 * belakangan ikut berfungsi. Vanilla — aman untuk bundel portal.
 */
export function initCopyDelegation(root = document) {
    if (root.__copyBound) return;
    root.__copyBound = true;
    root.addEventListener('click', (e) => {
        const btn = e.target.closest?.('[data-copy]');
        if (!btn) return;
        e.preventDefault();
        const label = btn.getAttribute('data-copy-label') || 'Teks';
        copyToClipboard(btn.getAttribute('data-copy'), label).then((ok) => {
            if (!ok) return;
            btn.setAttribute('data-copied', '');
            clearTimeout(btn.__copyTimer);
            btn.__copyTimer = setTimeout(() => btn.removeAttribute('data-copied'), 2000);
        });
    });
}

/**
 * Isian nominal (<x-currency>, atribut data-rupiah): format ribuan saat diketik.
 * Pengganti oninput inline (CSP, audit UI U-39). Posisi kursor dijaga relatif
 * terhadap ujung kanan supaya mengetik di tengah angka tidak melompat.
 */
export function initRupiahInputs(root = document) {
    if (root.__rupiahBound) return;
    root.__rupiahBound = true;
    root.addEventListener('input', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement) || !el.hasAttribute('data-rupiah')) return;
        const dariKanan = el.value.length - (el.selectionEnd ?? el.value.length);
        formatRupiahInput(el);
        const pos = Math.max(0, el.value.length - dariKanan);
        try {
            el.setSelectionRange(pos, pos);
        } catch {
            // input yang tidak mendukung seleksi — abaikan
        }
    });
}

export function initPasswordToggles(root = document) {
    if (root.__passwordToggleBound) return;
    root.__passwordToggleBound = true;

    root.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-password-toggle]');
        if (!btn) return;

        const input = document.getElementById(btn.getAttribute('data-password-toggle'));
        if (!input) return;

        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');

        const icon = btn.querySelector('i, svg');
        if (icon) {
            icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        }
    });
}

if (typeof window !== 'undefined') {
    window.formatRupiah = formatRupiah;
    window.formatTanggal = formatTanggal;
    window.parseRupiah = parseRupiah;
    window.parseNominal = parseNominal;
    window.formatRupiahInput = formatRupiahInput;
    window.debounce = debounce;
    window.csrfToken = csrfToken;
    window.copyToClipboard = copyToClipboard;
}
