/*
 * Antrean kesiapan aplikasi, dipakai kedua bundel.
 *
 * Skrip inline (flash toast, skrip halaman) memanggil window.onAppReady(cb) — sering
 * SEBELUM bundel modul (yang ditunda) dieksekusi. Stub di <head>
 * (components/partials/app-ready.blade.php) menampung callback itu ke
 * window.__appReadyQueue; fungsi di bawah menggantinya dengan versi nyata lalu
 * mengosongkan antrean. Tanpa stub, pemanggilan pertama melempar TypeError dan
 * pesan flash hilang (audit UI U-1).
 */
export function markAppReady() {
    window.__appReadyQueue = window.__appReadyQueue || [];
    window.onAppReady = (cb) => {
        document.readyState === 'loading'
            ? document.addEventListener('DOMContentLoaded', cb, { once: true })
            : queueMicrotask(cb);
    };
    window.__appLoaded = true;

    const q = window.__appReadyQueue;
    window.__appReadyQueue = [];
    if (Array.isArray(q)) {
        q.forEach((cb) => {
            try {
                cb();
            } catch (err) {
                console.error('[app:ready]', err);
            }
        });
    }
}
