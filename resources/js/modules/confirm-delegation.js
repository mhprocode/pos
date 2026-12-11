/*
 * Konfirmasi deklaratif untuk <form> (audit UI U-21, U-22). Dipakai kedua bundel;
 * yang berbeda hanya "penanya"-nya: admin memakai SweetAlert (confirm.js), portal
 * memakai <dialog> bawaan (confirm-native.js) supaya bundel portal tetap ringan.
 *
 * Atribut pada <form>:
 *   data-confirm="teks"            wajib; ringkasan tindakan (sebut nominal, NIM, bank)
 *   data-confirm-title="..."       judul (default "Konfirmasi Tindakan")
 *   data-confirm-ok="..."          label tombol setuju (default "Ya, Lanjutkan")
 *   data-confirm-danger            tombol setuju merah (aksi merusak/tak bisa dibatalkan)
 *   data-confirm-delete="label"    pintasan hapus
 *
 * Setelah disetujui, form dikirim dan tombolnya DIKUNCI (submit-lock) — klik kedua
 * selama halaman berpindah tidak lagi mengirim ulang tanpa bertanya.
 */
import { lockForm } from './submit-lock.js';

function opsiDariTarget(target, form) {
    const el = target || form;
    if (el.hasAttribute('data-confirm-delete') || form?.hasAttribute('data-confirm-delete')) {
        const label = el.getAttribute('data-confirm-delete') || form?.getAttribute('data-confirm-delete') || 'data ini';
        return {
            title: `Hapus ${label}?`,
            text: 'Tindakan ini permanen dan tidak dapat dibatalkan.',
            confirmText: 'Ya, Hapus',
            danger: true,
        };
    }
    return {
        title: el.getAttribute('data-confirm-title') || form?.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan',
        text: el.getAttribute('data-confirm') || form?.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan?',
        confirmText: el.getAttribute('data-confirm-ok') || form?.getAttribute('data-confirm-ok') || 'Ya, Lanjutkan',
        danger: el.hasAttribute('data-confirm-danger') || form?.hasAttribute('data-confirm-danger'),
    };
}

/**
 * @param {(opsi: {title: string, text: string, confirmText: string, danger: boolean}) => Promise<boolean>} tanya
 */
export function initConfirmDelegation(tanya) {
    if (document.__confirmBound) return;
    document.__confirmBound = true;

    // Simpan referensi tombol submitter yang diklik terakhir
    let lastSubmitter = null;
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('button[type="submit"], input[type="submit"], button:not([type])');
        if (btn) lastSubmitter = btn;
    }, true);

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        
        const pengirim = e.submitter && e.submitter.form === form ? e.submitter : (lastSubmitter && lastSubmitter.form === form ? lastSubmitter : form.querySelector('[data-confirm], [data-confirm-delete]'));
        const targetConfig = (pengirim && (pengirim.hasAttribute('data-confirm') || pengirim.hasAttribute('data-confirm-delete')))
            ? pengirim
            : (form.matches('[data-confirm], [data-confirm-delete]') ? form : null);

        if (!targetConfig) return;
        if (form.dataset.confirmed === 'true') return;

        e.preventDefault();
        if (form.dataset.asking === '1') return;
        form.dataset.asking = '1';

        let setuju = false;
        try {
            setuju = await tanya(opsiDariTarget(targetConfig, form));
        } catch (err) {
            console.error('[confirm-delegation]', err);
            if (typeof window !== 'undefined' && typeof window.createToast === 'function') {
                window.createToast('error', 'Konfirmasi Gagal', 'Terjadi kesalahan saat menampilkan dialog konfirmasi. Coba lagi.');
            }
        } finally {
            delete form.dataset.asking;
        }

        if (setuju) {
            form.dataset.confirmed = 'true';
            if (form.getAttribute('target') !== '_blank') {
                lockForm(form);
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(pengirim || undefined);
            } else {
                form.submit();
            }
        }
    });
}
