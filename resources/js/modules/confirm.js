import Swal from 'sweetalert2';
import { initConfirmDelegation as initDelegasi } from './confirm-delegation.js';

// Disimpan sebagai konstanta modul: mixin class TIDAK punya properti statis `.params`
// (itu milik instance), sehingga baca `fintechSwal.params.customClass` melempar TypeError.
const BASE_CUSTOM_CLASS = {
    popup: 'rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl font-sans max-w-md w-[calc(100vw-2rem)]',
    title: 'text-base font-extrabold text-slate-900 tracking-tight leading-snug',
    htmlContainer: 'text-xs text-slate-500 leading-relaxed mt-2',
    confirmButton: 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold text-xs h-9 px-4 text-white shadow-sm transition-all duration-150 active:scale-95 cursor-pointer',
    cancelButton: 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold text-xs h-9 px-4 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-2xs transition-all duration-150 active:scale-95 mr-2 cursor-pointer',
    actions: 'gap-2 mt-4',
};

export const fintechSwal = Swal.mixin({
    customClass: BASE_CUSTOM_CLASS,
    buttonsStyling: false,
    focusCancel: true,
});

export async function confirmAction({
    title = 'Konfirmasi Tindakan',
    text = 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
    html = null,
    icon = 'question',
    confirmButtonText = null,
    confirmText = 'Ya, Lanjutkan',
    cancelButtonText = null,
    cancelText = 'Batal',
    isDanger = false,
    danger = false,
    preConfirm = null,
    ...extra
} = {}) {
    const finalDanger = Boolean(isDanger || danger);
    const finalConfirmText = confirmButtonText || confirmText;
    const finalCancelText = cancelButtonText || cancelText;

    const baseConfirmClass = 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold text-xs h-9 px-4 text-white shadow-sm transition-all duration-150 active:scale-95 cursor-pointer';
    const confirmColorClass = finalDanger
        ? 'bg-rose-600 hover:bg-rose-700 active:bg-rose-800 border border-rose-600 shadow-rose-600/20'
        : 'bg-blue-600 hover:bg-blue-700 active:bg-blue-800 border border-blue-600 shadow-blue-600/20';

    const result = await fintechSwal.fire({
        title,
        text: html ? undefined : text,
        html: html || undefined,
        icon,
        showCancelButton: true,
        confirmButtonText: finalConfirmText,
        cancelButtonText: finalCancelText,
        reverseButtons: true,
        focusCancel: true,
        preConfirm,
        customClass: {
            ...BASE_CUSTOM_CLASS,
            confirmButton: `${baseConfirmClass} ${confirmColorClass}`,
        },
        ...extra,
    });

    // Kembalikan objek hasil SweetAlert2 apa adanya (kontrak: { isConfirmed, isDenied, isDismissed, value, ... }).
    // Seluruh konsumen memakai gaya `result.isConfirmed`, selaras konvensi Swal.fire().
    return result;
}

export async function confirmDelete(label = 'Data ini', opts = {}) {
    return confirmAction({
        title: `Hapus ${label}?`,
        text: 'Tindakan ini permanen dan tidak dapat dibatalkan.',
        icon: 'warning',
        confirmText: 'Ya, Hapus',
        cancelText: 'Batal',
        danger: true,
        ...opts,
    });
}

export function initConfirmDelegation() {
    initDelegasi(async (opsi) => {
        const res = await confirmAction({
            title: opsi.title,
            text: opsi.text,
            icon: opsi.danger ? 'warning' : 'question',
            confirmText: opsi.confirmText,
            danger: opsi.danger,
        });
        return Boolean(res && res.isConfirmed);
    });
}

if (typeof window !== 'undefined') {
    window.Swal = fintechSwal;
    window.fintechSwal = fintechSwal;
    window.confirmAction = confirmAction;
    window.confirmDialog = confirmAction;
    window.confirmDelete = confirmDelete;
}
