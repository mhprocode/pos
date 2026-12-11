/*
 * Bundel JS area admin.
 *
 * Alpine dicabut dari sini: ia diimpor dan di-start sebelumnya, tetapi tidak ada satu pun
 * pemakaian x-data, x-show, x-on, atau @click di seluruh view maupun modul JS. Beban mati
 * di setiap halaman.
 */
import TomSelect from 'tom-select';
import flatpickr from 'flatpickr';
import DataTable from 'datatables.net-dt';
import 'datatables.net-buttons-dt';
import 'datatables.net-buttons/js/buttons.colVis.mjs';
// Ikon: hanya dua bobot yang dipakai aplikasi ini. Dulu `all.min.css` ikut menarik
// fa-brands (112 kB) dan fa-v4compatibility (4 kB) di setiap halaman admin, padahal
// dari ratusan pemakaian ikon tidak ada satu pun fa-brands. Solid dipakai hampir
// di mana-mana; regular dipakai datepicker, empty-state, dan footer sidebar.
// Kalau suatu saat butuh ikon brand, tambahkan brands.min.css di sini.
import '@fortawesome/fontawesome-free/css/fontawesome.min.css';
import '@fortawesome/fontawesome-free/css/solid.min.css';
import '@fortawesome/fontawesome-free/css/regular.min.css';
import 'tom-select/dist/css/tom-select.css';
import 'flatpickr/dist/flatpickr.min.css';

import { createToast, escapeHtml, initToasts } from './modules/toast.js';
import { openModal, closeModal, initModalDelegation } from './modules/modal.js';
import { initDropdowns, closeAllDropdowns } from './modules/dropdown.js';
import { confirmAction, confirmDelete, initConfirmDelegation } from './modules/confirm.js';
import { formatRupiah, formatTanggal, csrfToken, initPasswordToggles, initCopyDelegation, initRupiahInputs } from './modules/format.js';
import { initSubmitLock, busy } from './modules/submit-lock.js';
import { markAppReady } from './modules/app-ready.js';
import { initTomSelect, initFlatpickr } from './modules/forms.js';
import { initSidebar } from './modules/sidebar.js';
import { initTabs } from './modules/tabs.js';
import { initServerTables } from './modules/tables.js';
import { initRowActions } from './modules/row-actions.js';
import { initModalFields } from './modules/modal-fields.js';
import { initFormValidation } from './modules/validate.js';

window.DataTable = DataTable;
window.escapeHtml = escapeHtml;
window.createToast = createToast;
window.openModal = openModal;
window.closeModal = closeModal;
window.formatTanggal = formatTanggal;
window.closeAllDropdowns = closeAllDropdowns;
window.csrfToken = csrfToken;

window.apiFetch = async function (url, options = {}) {
    const csrf = csrfToken();
    const headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf,
        ...(options.headers || {}),
    };
    if (options.body && !(options.body instanceof FormData) && typeof options.body === 'object') {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(options.body);
    }
    let res;
    try {
        res = await fetch(url, { ...options, headers });
    } catch (err) {
        // Koneksi putus / server mati: lempar pesan yang bisa dibaca user,
        // bukan "Failed to fetch" bawaan browser.
        console.error('[apiFetch]', err);
        throw new Error('Tidak dapat menghubungi server. Periksa koneksi Anda lalu coba lagi.');
    }
    const data = await res.json().catch(() => ({ success: false, message: 'Respon server tidak valid.' }));
    if (!res.ok && data.success === undefined) {
        data.success = false;
    }
    return data;
};

window.UI = {
    toast: {
        show: (t, title, text) => createToast(t, title, text),
        success: (title, text) => createToast('success', title, text),
        error: (title, text) => createToast('error', title, text),
        warning: (title, text) => createToast('warning', title, text),
        info: (title, text) => createToast('info', title, text),
    },
    modal: { open: openModal, close: closeModal },
    confirm: confirmAction,
    deleteConfirm: confirmDelete,
    busy,
    formatRupiah, formatTanggal, escapeHtml,
};

initToasts();
initModalDelegation();
initDropdowns();
initSidebar();
initPasswordToggles();
initCopyDelegation();
initRupiahInputs();
// Urutan penting: konfirmasi dulu (membatalkan submit sampai disetujui), baru
// kunci kirim-ganda (hanya mengunci submit yang tidak dibatalkan).
initConfirmDelegation();
initSubmitLock();

window.dtLanguageId = {
    emptyTable: '<div class="dt-empty"><div class="dt-empty-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></div><p class="dt-empty-title">Belum ada data</p><p class="dt-empty-hint">Data akan muncul di sini setelah ditambahkan atau disinkronkan.</p></div>',
    info: '<span class="dt-info-text">Menampilkan <span class="font-semibold text-slate-800">_START_</span>–<span class="font-semibold text-slate-800">_END_</span> dari <span class="font-bold text-slate-900">_TOTAL_</span> data</span>',
    infoEmpty: '<span class="dt-info-text text-slate-500 font-medium">Menampilkan 0 data</span>',
    infoFiltered: '<span class="text-slate-500 font-normal text-xs ml-1">(disaring dari _MAX_)</span>',
    lengthMenu: '<span class="dt-length-caption hidden sm:inline"><i class="fa-solid fa-list-ol text-slate-400 mr-1.5" aria-hidden="true"></i>Tampilkan:</span> _MENU_',
    search: '',
    searchPlaceholder: 'Cari data di tabel...',
    zeroRecords: '<div class="dt-empty"><div class="dt-empty-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></div><p class="dt-empty-title">Tidak ada data cocok</p><p class="dt-empty-hint">Coba ubah kata kunci atau bersihkan filter yang aktif.</p></div>',
    paginate: {
        first: '<i class="fa-solid fa-angles-left text-xs" aria-hidden="true"></i><span class="sr-only">Awal</span>',
        last: '<i class="fa-solid fa-angles-right text-xs" aria-hidden="true"></i><span class="sr-only">Akhir</span>',
        next: '<span class="hidden sm:inline text-xs mr-1 font-semibold">Berikutnya</span><i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>',
        previous: '<i class="fa-solid fa-chevron-left text-xs" aria-hidden="true"></i><span class="hidden sm:inline text-xs ml-1 font-semibold">Sebelumnya</span>'
    },
    buttons: { colvis: '<i class="fa-solid fa-sliders text-blue-600 mr-1.5" aria-hidden="true"></i><span>Atur Kolom</span>' },
    processing: '<div class="dt-processing-inner"><span class="dt-spinner"></span><span>Memuat data...</span></div>',
};

if (DataTable.defaults) {
    Object.assign(DataTable.defaults, {
        // `responsive` sengaja tidak diaktifkan: extension-nya sudah dicabut, dan
        // DataTables 2 tidak mengenal opsi itu lagi. Tampilan ponsel dibangun
        // sendiri oleh buildMobileCards() di datatables-server.js.
        autoWidth: false, processing: true,
        searchDelay: 400, pageLength: 10,
        lengthMenu: [
            [10, 25, 50, 100],
            ['10 baris', '25 baris', '50 baris', '100 baris']
        ],
        language: window.dtLanguageId,
    });
}

const initApp = () => {
    // Hanya select milik form (TomSelect DT length select JANGAN disentuh).
    window.initTomSelect('select.tom-select, select[data-tom-select]');
    window.initFlatpickr();
    document.querySelectorAll('form[data-validate]').forEach((f) => {
        window.initFormValidation(f);
    });
    // Tabel server-side menyala TERAKHIR: filter TomSelect harus sudah ada
    // (initServerTable memasang listener ke elemen asli <select>, bukan ke
    // widget TomSelect) dan kartu KPI harus sudah ada di DOM.
    initServerTables();
    initOutletSwitch();
    initRowActions();
    initModalFields();
    initTabs();
};

/**
 * Pengalih outlet langsung meng submits diri supaya filter outlet ikut terbawa
 * ke halaman tujuan. Tanpa ini, pindah outlet di halaman A hanya mengubah A.
 */
function initOutletSwitch() {
    document.querySelector('[data-outlet-switch] select')?.addEventListener('change', function () {
        this.form.submit();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp);
} else {
    initApp();
}

markAppReady();
