import flatpickr from 'flatpickr';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';
import TomSelect from 'tom-select';

function fpBase(el = null, extra = {}) {
    const d = (el && el.dataset) || {};
    const cfg = {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'j F Y',
        locale: Indonesian,
        disableMobile: true,
        allowInput: true,
        clickOpens: true,
        monthSelectorType: 'dropdown',
        ...extra,
    };

    if (d.fpMode) cfg.mode = d.fpMode;
    if (d.fpTime === 'true' || d.fpTime === '') {
        cfg.enableTime = true;
        cfg.dateFormat = 'Y-m-d H:i';
        cfg.altFormat = 'j F Y, H:i';
    }
    if (d.fpMin) cfg.minDate = d.fpMin;
    if (d.fpMax) cfg.maxDate = d.fpMax;

    const dlg = el && el.closest('dialog, .modal, [role="dialog"], .modal-overlay, .modal-content');
    if (dlg) {
        cfg.appendTo = dlg;
        const pin = (_, __, fp) => {
            if (fp && fp.calendarContainer) {
                fp.calendarContainer.style.position = 'fixed';
            }
        };
        const prevReady = cfg.onReady;
        const prevOpen = cfg.onOpen;
        cfg.onReady = (s, i, fp) => { pin(s, i, fp); prevReady && prevReady(s, i, fp); };
        cfg.onOpen = (s, i, fp) => { pin(s, i, fp); prevOpen && prevOpen(s, i, fp); };
    }

    return cfg;
}

export function initFlatpickr(selector = 'input.datepicker, [data-datepicker]') {
    // Sama seperti initTomSelect: terima pemilih, satu elemen, atau kumpulan elemen.
    const sasaran = selector instanceof Element
        ? [selector]
        : typeof selector === 'string'
            ? [...document.querySelectorAll(selector)]
            : [...(selector ?? [])];

    sasaran.forEach((el) => {
        if (el._flatpickr) return;
        const pasangan = el.dataset.datePair
            ? document.getElementById(el.dataset.datePair)
            : null;

        if (pasangan && !pasangan._flatpickr) {
            const fpDari = flatpickr(el, fpBase(el, {
                mode: 'single',
                onChange: (selectedDates) => {
                    const awal = selectedDates[0] || null;
                    if (awal) {
                        fpSampai.set('minDate', awal);
                        // Jika tanggal sampai sebelumnya lebih kecil dari tanggal mulai, sesuaikan
                        if (fpSampai.selectedDates[0] && fpSampai.selectedDates[0] < awal) {
                            fpSampai.setDate(awal, true);
                        }
                    } else {
                        fpSampai.set('minDate', null);
                    }
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                },
            }));

            const fpSampai = flatpickr(pasangan, fpBase(pasangan, {
                mode: 'single',
                minDate: el.value || null,
                onChange: () => {
                    pasangan.dispatchEvent(new Event('change', { bubbles: true }));
                },
            }));

            pasangan._flatpickr = fpSampai;

            if (el.value) fpDari.setDate(el.value, false);
            if (pasangan.value) fpSampai.setDate(pasangan.value, false);
        } else {
            flatpickr(el, fpBase(el));
        }
    });
}

const formatTanggal = (d) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

function tomBase(extra = {}) {
    const { render: customRender, ...rest } = extra || {};
    return {
        create: false,
        // Default-nya FALSE. Dengan allowEmptyOption, opsi `<option value="">`
        // dirender sebagai CHIP yang terpilih — sehingga "Semua status" tampil
        // seperti nilai yang sudah aktif dan owner salah baca tabelnya sudah
        // disaring. Selain itu, opsi kosong yang jadi placeholder adalah
        // tampilan yang benar untuk select filter; select form yang butuh
        // baris kosong yang benar-benar bisa dipilih opt-in lewat
        // data-allow-empty-option.
        allowEmptyOption: false,
        openOnFocus: true,
        closeAfterSelect: true,
        maxOptions: 250,
        highlight: true,
        diacritics: true,
        dropdownParent: 'body',
        ...rest,
        render: {
            option: (data, escape) => {
                const label = escape(data.text ?? data.label ?? data.value ?? '');
                const sub = data.sub ? `<span class="ts-opt-sub">${escape(data.sub)}</span>` : '';
                return `<div class="ts-opt"><span class="ts-opt-label">${label}</span>${sub}</div>`;
            },
            item: (data, escape) => `<span>${escape(data.text ?? data.label ?? data.value ?? '')}</span>`,
            ...(customRender || {}),
        },
    };
}

const DEFAULT_TOM_SELECTOR = [
    'select.tom-select',
    'select[data-tom-select]',
    '.filter-panel select:not([data-no-tom]):not([data-pager-size]):not([name$="_length"]):not(.flatpickr-monthDropdown-months)',
    '[data-table-card] select:not([data-no-tom]):not([data-pager-size]):not([name$="_length"]):not(.flatpickr-monthDropdown-months)',
    'dialog select:not([data-no-tom]):not([data-pager-size]):not([name$="_length"]):not(.flatpickr-monthDropdown-months)',
    '.modal select:not([data-no-tom]):not([data-pager-size]):not([name$="_length"]):not(.flatpickr-monthDropdown-months)',
].join(', ');

export function initTomSelect(selector = DEFAULT_TOM_SELECTOR, context = document) {
    const root = context instanceof Element || context instanceof Document ? context : document;

    // Sasaran boleh berupa pemilih, satu elemen, atau kumpulan elemen.
    //
    // Bentuk elemen diperlukan karena baris form yang dibuat dinamis sudah memegang node-nya
    // sendiri — memaksanya menebak pemilih akan gagal untuk node yang belum ada di DOM saat
    // pemilih itu ditulis. Sebelumnya parameter ini dilewatkan langsung ke querySelectorAll,
    // sehingga memanggilnya dengan elemen melempar SyntaxError di dalam antrean onAppReady:
    // pesannya tertelan, select-nya diam-diam tidak berhias, dan tidak ada yang tahu.
    const sasaran = selector instanceof Element
        ? [selector]
        : typeof selector === 'string'
            ? [...root.querySelectorAll(selector)]
            : [...(selector ?? [])];

    sasaran.forEach((el) => {
        if (el.closest('.flatpickr-calendar, .flatpickr-monthDropdown-months')) return;
        if (el.tomselect) {
            el.tomselect.setValue(el.value, true);
            return;
        }
        const ph = el.querySelector('option[value=""]');
        const inDialog = el.closest('dialog, .modal, [role="dialog"], .modal-overlay, .modal-content');
        const ts = new TomSelect(el, tomBase({
            placeholder: ph ? ph.textContent.trim() : (el.getAttribute('placeholder') || 'Pilih...'),
            allowEmptyOption: el.hasAttribute('data-allow-empty-option'),
            // null di dalam dialog = dropdown tetap di wrapper bawah kontrol,
            // supaya tidak terkliping overflow dialog.
            dropdownParent: inDialog ? null : 'body',
        }));
        if (ts.wrapper) {
            // Kelas gaya <select> asli ikut ter-copy ke wrapper, lalu bentrok
            // dengan .ts-control milik TomSelect (dua border, dua radius, dua
            // tinggi). Buang semua, gaya yang berlaku tetap milik pos.css.
            ts.wrapper.classList.remove(
                'pos-select', 'pos-input',
                'pl-3.5', 'pr-9', 'px-3.5', 'h-10',
                'border', 'border-slate-300', 'border-rose-400', 'shadow-2xs'
            );
            if (el.getAttribute('aria-invalid') === 'true' || el.classList.contains('is-invalid')) {
                ts.wrapper.classList.add('has-error');
            }
        }
        ts.on('change', () => {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

if (typeof window !== 'undefined') {
    window.flatpickr = flatpickr;
    window.TomSelect = TomSelect;
    window.initFlatpickr = initFlatpickr;
    window.initTomSelect = initTomSelect;
}
