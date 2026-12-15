# Spec Batch 2 — Perbaikan Bug Transaksi Inti & UI Android POS

- **Slug:** `2026-12-15-2130-batch2-android-pos-fixes`
- **Tanggal:** 2026-12-15 21:30 WIB
- **Repo:** `d:\developer\android\kebab\android` (dokumen Spec/Plan/Log di `c:\laragon\www\kebab-app\web\.agents\`)
- **Status:** Disetujui (Opsi B — Batch 2 dari 2)

---

## 1. Tujuan
Menyelesaikan 5 bug transaksi inti dan bug UI operasional di Android POS (`id.bang_amir.kebab`) tanpa regresi, serta melengkapi unit test dengan `RepositoryPalsu` (nol panggilan HTTP nyata saat unit test).

---

## 2. Scope In
1. **Startup 401 Storm & Kebocoran State Antar Akun (`NavGraph.kt`, `PosViewModel.kt`, `AbsensiViewModel.kt`, `KasShiftViewModel.kt`, `HomeScreen.kt`, `PenyimpananLokal.kt`):**
   - Jangan memanggil endpoint terproteksi di `init {}` ViewModel jika user belum login (`!SessionManager.isLoggedIn()`), atau pindahkan trigger pemuatan data awal ke saat sudah login (`HOME` / `onLoginSuccess`).
   - Saat logout (`HomeScreen` / `AuthViewModel`), reset seluruh state in-memory di `PosViewModel`, `AbsensiViewModel`, `KasShiftViewModel`, serta bersihkan cache lokal (`PenyimpananLokal`) bila perlu (atau reset state menu/keranjang/riwayat/dashboard/absensi/kasShift) sehingga akun berikutnya tidak melihat data akun sebelumnya.
2. **Harga Online Salah di Keranjang & Antrean Offline (`Models.kt`, `PosViewModel.kt`, `PosScreen.kt`, `PaymentScreen.kt`):**
   - `CartItem` menyimpan/menghitung `hargaSatuanItem` berdasarkan `jenisPesanan` (menggunakan `produk.hargaUntuk(jenisPesanan)`), bukan hardcoded `produk.harga`.
3. **Grup Opsi `tambahan` Multi-Select & Update Harga Modal (`PosScreen.kt`):**
   - Ubah state pemilihan opsi di `ProductDetailBottomSheet` agar grup bertipe `"tambahan"` mendukung **multi-select** (`Set<OpsiDto>` / `Map<Int, List<OpsiDto>>`), sedangkan grup `"pilihan"` / wajib tetap single-select.
   - Perbaiki `remember(...)` pada perhitungan total modal agar reaktif terhadap **isi** pilihan opsi, bukan hanya `.size`.
4. **Default `platformOnline` & Cek `isUangCukup` (`PaymentScreen.kt`):**
   - Hapus `"Offline"` dari `PLATFORM_ONLINE_OPTIONS` atau pastikan default saat `jenisPesanan == "online"` adalah platform online valid (mis. `"GoFood"`, bukan `"Offline"`).
   - Nonaktifkan/validasi tombol `"Bayar Sekarang"` saat metode tunai dan `!isUangCukup`.
5. **Antrean Offline, Stale Struk & Draf Yatim (`PosViewModel.kt`, `PenyimpananLokal.kt`, `PaymentScreen.kt`, `HistoryScreen.kt`):**
   - **Antrean > 50 item (Keputusan User):** Tolak penyimpanan baru jika `antrean().size >= MAKS_ANTREAN` (50) dan tampilkan pesan error jelas ke kasir; **jangan** diam-diam membuang pesanan paling lama.
   - **Diskon di Antrean Offline:** Teruskan `diskon` & `diskonAlasan` yang diinput kasir ke `antrekanPesanan()`.
   - **Retry Counter `kirimAntrean`:** Filter hanya item `!it.sukses` saat menaikkan `percobaan` dan menyimpan `pesanError` untuk **semua** item yang gagal di batch.
   - **Stale Struk di `HistoryScreen`:** Bersihkan `_currentStruk.value = null` sebelum `loadStruk(id)` sehingga struk lama tidak tampil atau tercetak.
   - **Lanjutkan Pembayaran Draf (`muatDrafKeKeranjang`):** Catat/pertahankan `pesananId` sebagai `_draftOrder` (atau hapus/update draf yang sama) sehingga tidak meninggalkan draf yatim di server.
6. **Bug UI Operasional (`KasShiftScreen.kt`, `WidgetMemberPromo.kt`):**
   - `KasShiftScreen`: tombol `"Muat Ulang Data"` memanggil `viewModel.loadStatus()`; input `modalAwal` tidak valid menampilkan error validasi (bukan diam-diam `0L`).
   - `WidgetMemberPromo`: format nilai promo sesuai `promo.tipe` (`"persen"` -> `"10%"`, `"nominal"` -> `"Rp ..."`).

---

## 3. Acceptance Criteria
1. Membuka aplikasi dalam keadaan belum login tidak memicu request API 401 dan tidak menampilkan banner palsu *"Sesi berakhir"*.
2. Logout membersihkan state `PosViewModel`, `AbsensiViewModel`, dan `KasShiftViewModel`.
3. Saat `jenisPesanan == "online"`, `CartItem` menghitung subtotal dengan `hargaOnline`.
4. Di modal detail produk, grup `tambahan` bisa memilih >1 opsi dan tombol `"Tambah (Rp ...)"` langsung berubah saat mengganti varian tunggal.
5. `PaymentScreen` tidak mengirim `"Offline"` sebagai default `platform_online`, dan tombol Bayar menolak pembayaran tunai yang kurang.
6. `PenyimpananLokal.tambahAntrean()` menolak item ke-51 dan mengembalikan status gagal; `antrekanPesanan()` menyimpan `diskon` & `diskonAlasan`; `kirimAntrean()` memperbarui retry counter semua item gagal.
7. `HistoryScreen` membersihkan struk lama sebelum memuat struk baru; `muatDrafKeKeranjang` mempertahankan `draftOrder` ID.
8. `KasShiftScreen` tombol muat ulang memanggil `loadStatus()` & validasi `modalAwal`; `WidgetMemberPromo` menampilkan `%` untuk promo persen.
9. `.\gradlew testDebugUnitTest` lulus 100% (termasuk unit test baru dengan `RepositoryPalsu`).
