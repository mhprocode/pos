/*
 * Toast (audit UI U-8).
 *
 * - Galat dan peringatan TIDAK hilang sendiri: pesan penolakan sering memuat
 *   angka/nomor yang perlu dibaca ulang atau disalin. Sukses bertahan 6 detik.
 * - Teks bisa diseleksi (tidak ada select-none) supaya nomor VA/kwitansi bisa disalin.
 * - Pengumuman pembaca layar lewat dua wilayah live yang sudah ada sejak awal
 *   (polite untuk sukses/info, assertive untuk galat/peringatan); kotak toast
 *   visual sendiri tidak memakai role supaya tidak diumumkan dua kali.
 * - Timer berhenti saat kursor ATAU fokus papan tik ada di dalam toast (WCAG 2.2.1).
 */
const TOAST_CFG = {
    success: { icon: 'fa-solid fa-circle-check', wrap: 'bg-emerald-50 text-emerald-600 ring-1 ring-emerald-500/20', bar: 'bg-emerald-500', ms: 6000 },
    error: { icon: 'fa-solid fa-circle-xmark', wrap: 'bg-rose-50 text-rose-600 ring-1 ring-rose-500/20', bar: 'bg-rose-500', ms: 0 },
    danger: { icon: 'fa-solid fa-circle-xmark', wrap: 'bg-rose-50 text-rose-600 ring-1 ring-rose-500/20', bar: 'bg-rose-500', ms: 0 },
    warning: { icon: 'fa-solid fa-triangle-exclamation', wrap: 'bg-amber-50 text-amber-700 ring-1 ring-amber-500/20', bar: 'bg-amber-500', ms: 0 },
    info: { icon: 'fa-solid fa-circle-info', wrap: 'bg-blue-50 text-blue-600 ring-1 ring-blue-500/20', bar: 'bg-blue-500', ms: 6000 },
};

const CONTAINER_CLASS = 'fixed top-4 right-4 z-[999999] flex flex-col gap-2.5 pointer-events-none max-w-sm w-[calc(100vw-2rem)]';

function getToastContainer() {
    let container = document.getElementById('app-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'app-toast-container';
        container.className = CONTAINER_CLASS;
        document.body.appendChild(container);
    }
    return container;
}

function liveRegion(assertive) {
    const id = assertive ? 'app-toast-live-assertive' : 'app-toast-live-polite';
    let el = document.getElementById(id);
    if (!el) {
        el = document.createElement('div');
        el.id = id;
        el.className = 'sr-only';
        el.setAttribute('aria-live', assertive ? 'assertive' : 'polite');
        el.setAttribute('aria-atomic', 'true');
        document.body.appendChild(el);
    }
    return el;
}

function umumkan(assertive, teks) {
    const el = liveRegion(assertive);
    el.textContent = '';
    // Jeda singkat: sebagian pembaca layar mengabaikan perubahan yang terjadi
    // di tick yang sama dengan pengosongan.
    setTimeout(() => { el.textContent = teks; }, 60);
}

export function escapeHtml(str) {
    if (str == null) return '';
    return String(str).replace(/[&<>"']/g, (m) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[m]));
}

/**
 * @param {'success'|'error'|'danger'|'warning'|'info'} type
 * @param {number} [duration] ms; 0 = tetap sampai ditutup. Default per jenis.
 */
export function createToast(type = 'info', title = '', text = '', duration) {
    const config = TOAST_CFG[type] || TOAST_CFG.info;
    const ms = duration === undefined || duration === null ? config.ms : Number(duration);
    const root = getToastContainer();

    if (root.children.length >= 5) {
        root.firstElementChild?.remove();
    }

    // Liveregion dibuat lebih dulu (sebelum toast pertama tampil) oleh initToasts();
    // ini hanya jaring pengaman bila modul dipakai tanpa init.
    const assertive = type === 'error' || type === 'danger' || type === 'warning';
    umumkan(assertive, [title, text].filter(Boolean).join('. '));

    const toast = document.createElement('div');
    toast.className = 'pointer-events-auto relative overflow-hidden flex items-start gap-3.5 p-4 rounded-2xl bg-white/95 backdrop-blur-xl border border-slate-200/90 shadow-xl shadow-slate-900/10 transform transition-all duration-300 translate-x-12 opacity-0';
    toast.dataset.toastType = type;

    const safeTitle = title ? `<p class="text-[13px] font-bold text-slate-800 tracking-tight leading-snug">${escapeHtml(title)}</p>` : '';
    const safeText = text ? `<p class="text-xs text-slate-600 mt-0.5 leading-relaxed break-words">${escapeHtml(text)}</p>` : '';

    toast.innerHTML = `
        <div class="w-8 h-8 rounded-full ${config.wrap} flex items-center justify-center shrink-0 text-sm shadow-xs" aria-hidden="true">
            <i class="${config.icon}"></i>
        </div>
        <div class="flex-1 min-w-0 pt-0.5">
            ${safeTitle}
            ${safeText}
        </div>
        <button type="button" aria-label="Tutup notifikasi" class="text-slate-500 hover:text-slate-700 w-7 h-7 flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors shrink-0 text-xs mt-0.5 cursor-pointer">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
        ${ms > 0 ? `<div class="toast-progress absolute bottom-0 left-0 right-0 h-0.5 ${config.bar}" style="transform: scaleX(1); transform-origin: left;"></div>` : ''}
    `;

    root.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.remove('translate-x-12', 'opacity-0');
    });

    const bar = toast.querySelector('.toast-progress');
    let timerId;
    let startTime = Date.now();
    let remainingTime = ms;

    const dismiss = () => {
        if (toast.dataset.dismissed) return;
        toast.dataset.dismissed = '1';
        clearTimeout(timerId);
        toast.classList.add('translate-x-12', 'opacity-0', 'scale-95');
        setTimeout(() => toast.remove(), 300);
    };

    const runTimer = (sisa) => {
        if (ms <= 0) return;
        startTime = Date.now();
        if (bar) {
            bar.style.transition = `transform ${sisa}ms linear`;
            bar.style.transform = 'scaleX(0)';
        }
        timerId = setTimeout(dismiss, sisa);
    };

    const pause = () => {
        if (ms <= 0) return;
        clearTimeout(timerId);
        remainingTime -= Date.now() - startTime;
        if (bar) {
            bar.style.transition = 'none';
            bar.style.transform = `scaleX(${Math.max(0, remainingTime / ms)})`;
        }
    };

    const resume = () => {
        if (ms <= 0 || toast.matches(':hover') || toast.contains(document.activeElement)) return;
        if (remainingTime > 0) runTimer(remainingTime);
        else dismiss();
    };

    runTimer(remainingTime);

    toast.addEventListener('mouseenter', pause);
    toast.addEventListener('mouseleave', resume);
    toast.addEventListener('focusin', pause);
    toast.addEventListener('focusout', () => setTimeout(resume, 0));

    toast.querySelector('button')?.addEventListener('click', (e) => {
        e.stopPropagation();
        dismiss();
    });

    return { dismiss, element: toast };
}

/** Siapkan wilayah live sejak halaman dimuat (harus ada sebelum isinya berubah). */
export function initToasts() {
    if (typeof document === 'undefined' || !document.body) return;
    liveRegion(false);
    liveRegion(true);
}

if (typeof window !== 'undefined') {
    window.createToast = createToast;
    window.escapeHtml = escapeHtml;
    window.showToast = function (icon, title, opts = {}) {
        const type = ({ success: 'success', error: 'error', warning: 'warning', info: 'info', danger: 'error' })[icon] || 'info';
        return createToast(type, title, opts && opts.text ? opts.text : '');
    };
}
