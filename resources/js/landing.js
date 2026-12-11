/**
 * Penyaring papan menu di halaman depan.
 *
 * Karena daftar harga yang bisa berbeda antar outlet — "mulai Rp 12.000",
 * "Extra Daging +Rp 5.000" — jauh lebih cepat dibaca kalau pelanggan bisa
 * mengetik "pedas" daripada menggulir dua puluh baris.
 *
 * Sifatnya tambahan, bukan syarat: tanpa JavaScript semua menu tetap
 * tampil utuh (kontrol saringan disembunyikan di markup lewat atribut
 * `hidden`, dan baris ini hanya menyingkapkannya setelah semua kontrol
 * benar-benar siap). Tidak ada framework, tidak ada state global, tidak
 * ada fetch — seluruh isinya sudah ada di HTML.
 */
const cari = document.querySelector('[data-cari-menu]')
const panel = document.querySelector('[data-awal]')
const tombolKategori = [...document.querySelectorAll('[data-kategori]')]
const blok = [...document.querySelectorAll('[data-kategori-blok]')]
const item = [...document.querySelectorAll('.lp-item')]
const hasil = document.querySelector('[data-hasil-menu]')
const kosong = document.querySelector('[data-menu-kosong]')
const cetak = document.querySelector('[data-cetak]')

/**
 * Normalisasi teks pencarian: huruf kecil + spasi rapat. Teks dari server
 * (`data-cari`) sudah huruf kecil; ini menyamakan sisi klien supaya
 * "Roti  Maryam" dan "roti maryam" menemukan baris yang sama.
 *
 * @param {string} teks
 * @returns {string}
 */
const rapi = (teks) => teks.trim().toLowerCase().replace(/\s+/g, ' ')

/** Kategori aktif; string kosong berarti "semua". */
let kategori = ''
let kata = ''

if (cari && panel && item.length > 0) {
  /**
   * Terapkan dua filter (kategori + kata kunci) ke seluruh baris menu.
   * Blok kategori ikut disembunyikan kalau semua barisnya tersaring, supaya
   * tidak ada judul kategori yang menggantung tanpa isi.
   */
  const terapkan = () => {
    let terlihat = 0

    for (const baris of item) {
      const blokBaris = baris.closest('[data-kategori-blok]')
      const samaKategori = !kategori || (blokBaris && blokBaris.dataset.kategoriBlok === kategori)
      const cocokKata = !kata || baris.dataset.cari.includes(kata)

      baris.hidden = !(samaKategori && cocokKata)
      if (!baris.hidden) terlihat += 1
    }

    for (const satuBlok of blok) {
      const sisa = satuBlok.querySelectorAll('.lp-item:not([hidden])').length
      satuBlok.hidden = sisa === 0
    }

    if (hasil) {
      hasil.textContent = terlihat === item.length
        ? `${terlihat} menu`
        : `${terlihat} dari ${item.length} menu`
    }

    if (kosong) kosong.hidden = terlihat > 0
  }

  cari.addEventListener('input', () => {
    kata = rapi(cari.value)
    terapkan()
  })

  // Escape di kolom cari = kembalikan ke semua menu, cara yang biasa
  // dipakai orang setelah mengetik terlalu banyak.
  cari.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Escape') return

    cari.value = ''
    kata = ''
    terapkan()
  })

  for (const tombol of tombolKategori) {
    tombol.setAttribute('aria-pressed', tombol.dataset.kategori === '' ? 'true' : 'false')

    tombol.addEventListener('click', () => {
      kategori = tombol.dataset.kategori

      for (const lain of tombolKategori) {
        const aktif = lain === tombol
        lain.classList.toggle('is-aktif', aktif)
        lain.setAttribute('aria-pressed', aktif ? 'true' : 'false')
      }

      terapkan()
    })
  }

  terapkan()

  // Semua kontrol sudah terpasang: baris saringan boleh muncul.
  panel.hidden = false
}

if (cetak) {
  cetak.addEventListener('click', () => window.print())
}

const lightbox = document.querySelector('[data-lightbox]')
const tombolFoto = [...document.querySelectorAll('[data-foto-buka]')]

if (lightbox && tombolFoto.length > 0 && typeof lightbox.showModal === 'function') {
  const gambar = lightbox.querySelector('[data-lightbox-gambar]')
  const kategoriEl = lightbox.querySelector('[data-lightbox-kategori]')
  const namaEl = lightbox.querySelector('[data-lightbox-nama]')
  const hargaEl = lightbox.querySelector('[data-lightbox-harga]')
  const opsiEl = lightbox.querySelector('[data-lightbox-opsi]')
  const bingkai = lightbox.querySelector('[data-lightbox-bingkai]')
  const tutupBtn = lightbox.querySelector('[data-lightbox-tutup]')
  const sebelumBtn = lightbox.querySelector('[data-lightbox-sebelum]')
  const sesudahBtn = lightbox.querySelector('[data-lightbox-sesudah]')
  const urutanEl = lightbox.querySelector('[data-lightbox-urutan]')
  const gerakKurang = window.matchMedia('(prefers-reduced-motion: reduce)')

  let daftarAktif = []
  let indeksAktif = 0
  let sedangMenutup = false

  const fotoTerlihat = () => tombolFoto.filter((tombol) => {
    const baris = tombol.closest('.lp-item')
    const blokMenu = tombol.closest('[data-kategori-blok]')
    return (!baris || !baris.hidden) && (!blokMenu || !blokMenu.hidden)
  })

  const tampilkan = (tombol) => {
    daftarAktif = fotoTerlihat()
    indeksAktif = Math.max(0, daftarAktif.indexOf(tombol))

    const sumber = tombol.dataset.fotoSrc || ''
    const nama = tombol.dataset.fotoNama || ''
    const harga = tombol.dataset.fotoHarga || ''
    const kat = tombol.dataset.fotoKategori || ''

    if (gambar) {
      gambar.src = sumber
      gambar.alt = nama ? `Foto ${nama}` : ''
    }
    if (kategoriEl) kategoriEl.textContent = kat
    if (namaEl) namaEl.textContent = nama
    if (hargaEl) hargaEl.textContent = harga

    if (opsiEl) {
      const baris = tombol.closest('.lp-item')
      const opsiAsli = baris ? [...baris.querySelectorAll('.lp-item-opsi')] : []
      opsiEl.replaceChildren(...opsiAsli.map((el) => el.cloneNode(true)))
      opsiEl.hidden = opsiAsli.length === 0
    }

    const banyak = daftarAktif.length > 1
    if (sebelumBtn) sebelumBtn.hidden = !banyak
    if (sesudahBtn) sesudahBtn.hidden = !banyak
    if (urutanEl) {
      urutanEl.textContent = `${indeksAktif + 1} / ${daftarAktif.length}`
      urutanEl.hidden = !banyak
    }
  }

  const geser = (arah) => {
    if (daftarAktif.length < 2) return
    indeksAktif = (indeksAktif + arah + daftarAktif.length) % daftarAktif.length
    tampilkan(daftarAktif[indeksAktif])
  }

  const buka = (tombol) => {
    sedangMenutup = false
    lightbox.classList.remove('is-menutup')
    tampilkan(tombol)
    if (!lightbox.open) lightbox.showModal()
    document.body.classList.add('lp-modal-buka')
  }

  const selesaikanTutup = () => {
    sedangMenutup = false
    lightbox.classList.remove('is-menutup')
    if (lightbox.open) lightbox.close()
    document.body.classList.remove('lp-modal-buka')
  }

  const tutup = () => {
    if (!lightbox.open || sedangMenutup) return
    if (gerakKurang.matches) {
      selesaikanTutup()
      return
    }

    sedangMenutup = true
    lightbox.classList.add('is-menutup')
    window.setTimeout(selesaikanTutup, 170)
  }

  for (const tombol of tombolFoto) {
    tombol.addEventListener('click', () => buka(tombol))
  }

  if (tutupBtn) tutupBtn.addEventListener('click', tutup)
  if (sebelumBtn) sebelumBtn.addEventListener('click', () => geser(-1))
  if (sesudahBtn) sesudahBtn.addEventListener('click', () => geser(1))

  lightbox.addEventListener('click', (ev) => {
    if (ev.target === lightbox) tutup()
  })

  lightbox.addEventListener('cancel', (ev) => {
    ev.preventDefault()
    tutup()
  })

  lightbox.addEventListener('close', () => {
    sedangMenutup = false
    lightbox.classList.remove('is-menutup')
    document.body.classList.remove('lp-modal-buka')
  })

  document.addEventListener('keydown', (ev) => {
    if (!lightbox.open) return
    if (ev.key === 'ArrowLeft') {
      ev.preventDefault()
      geser(-1)
    } else if (ev.key === 'ArrowRight') {
      ev.preventDefault()
      geser(1)
    }
  })

  if (bingkai) {
    let sentuhX = 0
    let sentuhY = 0

    bingkai.addEventListener('touchstart', (ev) => {
      if (ev.touches.length !== 1) return
      sentuhX = ev.touches[0].clientX
      sentuhY = ev.touches[0].clientY
    }, { passive: true })

    bingkai.addEventListener('touchend', (ev) => {
      if (ev.changedTouches.length !== 1) return
      const dx = ev.changedTouches[0].clientX - sentuhX
      const dy = ev.changedTouches[0].clientY - sentuhY
      if (Math.abs(dx) > 42 && Math.abs(dx) > Math.abs(dy) * 1.2) {
        geser(dx < 0 ? 1 : -1)
      }
    }, { passive: true })
  }
}