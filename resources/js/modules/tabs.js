/*
 * Tab deklaratif.
 *
 * Kontrak: tombol apa pun dengan `data-tab-target="<id panel>"` menjadi tab
 * untuk panel ber-`id` itu. Panel harus sudah membawa `role="tabpanel"` dan
 * `aria-labelledby`, tombol harus sudah membawa `role="tab"` dan
 * `aria-controls`. JS ini hanya menyalakan/mematikan, bukan membuat markup,
 * supaya halaman yang belum sempat di-JS tetap menampilkan semua panel (dan
 * membacanya lewat screen reader) alih-alih gagal total.
 *
 * Yang dibedakan dari versi lama (`switchTab(id, this)` + `style.display`):
 *
 * 1. Penandaan aktif lewat atribut `hidden`, bukan `style.display`. Atribut
 *    `hidden` ikut mengeluarkan elemen dari accessibility tree;
 *    `display:none` yang dipasang lewat style hanya menyembunyikan secara
 *    visual, jadi pembaca layar masih bisa mendarat di panel yang sudah mati.
 * 2. Panah kiri/kanan berpindah tab (WAI-ARIA Authoring Practices), supaya
 *    keyboard tidak terjebak di satu tab.
 * 3. Tab aktif disimpan di location.hash. Dulu pindah ke tab "Akun Pengguna",
 *    lalu memuat ulang halaman (F5), selalu balik ke tab pertama, padahal
 *    tempat terakhir yang sedang dikerjakan justru yang dicari lagi.
 */

let _tabsBound = false;

function panelDari(btn) {
  return document.getElementById(btn.dataset.tabTarget);
}

/*
 * Kumpulan tab milik satu tablist.
 *
 * DAHULU tablist dicari dari PANEL (`panel.closest('[role=tablist]')`).
 * Panel bukan anak dari tablist — keduanya saudara — jadi closest() selalu
 * null, fungsi ini selalu mengembalikan satu tombol, dan hanya tab yang diklik
 * yang berubah status. Akibatnya dua panel sekaligus tampil dan dua tab
 * sama-sama beraria-selected="true".
 *
 * Tablist dicari dari TOMBOL karena di situlah dia benar-benar berada.
 */
function tabsDari(btn) {
  const list = btn.closest('[role="tablist"]');
  if (list) return [...list.querySelectorAll('[role="tab"]')];
  return panelDari(btn) ? [btn] : [];
}

export function initTabs() {
  if (_tabsBound) return;
  _tabsBound = true;

  const aktifkan = (btn, { tulisHash = true } = {}) => {
    const panel = panelDari(btn);
    if (!panel) return;

    for (const lain of tabsDari(btn)) {
      const p = panelDari(lain);
      const nyala = lain === btn;
      lain.setAttribute('aria-selected', nyala ? 'true' : 'false');
      lain.tabIndex = nyala ? 0 : -1;
      if (p) p.hidden = !nyala;
    }

    const id = btn.dataset.tabTarget;
    if (tulisHash && id && location.hash.slice(1) !== id) {
      // replaceState, bukan location.hash: menulis hash memicu loncatan
      // scroll dan menambah satu entri riwayat per klik.
      history.replaceState(null, '', '#' + id);
    }
  };

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-tab-target]');
    if (btn) aktifkan(btn);
  });

  document.addEventListener('keydown', (e) => {
    const btn = e.target.closest('[role="tab"]');
    if (!btn || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;

    const semua = tabsDari(btn);
    if (semua.length < 2) return;
    e.preventDefault();

    const i = semua.indexOf(btn);
    let tujuan = i;
    if (e.key === 'ArrowRight') tujuan = (i + 1) % semua.length;
    if (e.key === 'ArrowLeft') tujuan = (i - 1 + semua.length) % semua.length;
    if (e.key === 'Home') tujuan = 0;
    if (e.key === 'End') tujuan = semua.length - 1;

    aktifkan(semua[tujuan]);
    semua[tujuan].focus();
  });

  // Tab dari URL (#pengguna) menang atas tab pertama yang ditandai selected
  // di markup, supaya tautan masuk ke /pengaturan#shift benar-benar membuka
  // tab shift.
  const pulihkan = () => {
    const dariHash = location.hash.slice(1);
    const btn = dariHash
      ? document.querySelector(`[data-tab-target="${CSS.escape(dariHash)}"]`)
      : document.querySelector('[role="tab"][aria-selected="true"]');
    if (btn) aktifkan(btn, { tulisHash: false });
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pulihkan);
  } else {
    pulihkan();
  }
}

if (typeof window !== 'undefined') {
  window.initTabs = initTabs;
}