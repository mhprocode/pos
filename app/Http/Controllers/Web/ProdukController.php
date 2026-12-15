<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\GrupOpsi;
use App\Models\KategoriProduk;
use App\Models\KomponenPaket;
use App\Models\OpsiBahan;
use App\Models\OpsiProduk;
use App\Models\Outlet;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use App\Models\ResepProduk;
use App\Support\Angka;
use App\Support\FotoProduk;
use App\Support\JejakAudit;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProdukController extends Controller
{
    public function index(Request $request)
    {
        $kategoriList = KategoriProduk::orderBy('urutan')->get();
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $selectedOutletId = (int) $request->query('outlet_id', $outlets->first()?->id ?? 1);

        return view('menu.index', compact('kategoriList', 'outlets', 'selectedOutletId'));
    }

    /**
     * Sumber data tabel menu — server-side.
     *
     * Harga, HPP, dan margin diambil dari view MySQL (`v_stok_produk`,
     * `v_hpp_produk`) supaya angka yang dilihat owner sama persis dengan yang
     * dipakai mesin saat menghitung laba — bukan versi hitung ulang di PHP
     * yang bisa berbeda kalau resepnya diubah.
     */
    public function data(Request $request)
    {
        $kategori = KategoriProduk::orderBy('urutan')->pluck('nama', 'id');

        return ServerTable::respond($request, function () use ($request) {
            $outlets = Outlet::where('aktif', true)->pluck('nama', 'id');
            $outletId = (int) $request->query('outlet_id', $outlets->keys()->first() ?? 1);

            $q = DB::table('produk as p')
                ->leftJoin('kategori_produk as k', 'k.id', '=', 'p.kategori_id')
                ->leftJoin('v_hpp_produk as h', 'h.produk_id', '=', 'p.id_produk')
                ->leftJoin('v_stok_produk as s', function ($j) use ($outletId) {
                    $j->on('s.produk_id', '=', 'p.id_produk')->where('s.outlet_id', '=', $outletId);
                })
                ->select([
                    'p.id_produk', 'p.kode', 'p.nama', 'p.jenis', 'p.harga_jual',
                    'p.harga_online', 'p.aktif', 'p.kategori_id', 'p.foto',
                    'k.nama as kategori_nama',
                    'h.hpp', 'h.margin_persen',
                    's.sisa_porsi', 's.bisa_dijual', 's.harga_jual as harga_outlet',
                ]);

            if ($request->filled('kategori_id')) {
                $q->where('p.kategori_id', (int) $request->input('kategori_id'));
            }
            if ($request->filled('jenis') && in_array($request->input('jenis'), ['racikan', 'beli_jadi', 'paket'], true)) {
                $q->where('p.jenis', $request->input('jenis'));
            }
            if ($request->filled('status')) {
                match ($request->input('status')) {
                    'aktif' => $q->where('p.aktif', 1),
                    'nonaktif' => $q->where('p.aktif', 0),
                    'habis' => $q->where('s.sisa_porsi', '<=', 0),
                    'terlaris' => $q,
                    default => null,
                };
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['p.nama', 'p.kode', 'k.nama'],
                orderColumns: [
                    0 => 'p.kode',
                    1 => 'p.nama',
                    2 => 'p.harga_jual',
                    3 => 'h.hpp',
                    4 => 'h.margin_persen',
                    5 => 's.sisa_porsi',
                ],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, '
                            COUNT(*) AS total,
                            SUM(CASE WHEN p.aktif = 1 THEN 1 ELSE 0 END) AS aktif,
                            SUM(CASE WHEN COALESCE(s.sisa_porsi, 0) <= 0 THEN 1 ELSE 0 END) AS habis,
                            SUM(CASE WHEN COALESCE(h.margin_persen, 0) < 0 THEN 1 ELSE 0 END) AS merugi,
                            COALESCE(AVG(h.margin_persen), 0) AS margin_rata,
                            COALESCE(SUM(CASE WHEN p.aktif = 1 AND COALESCE(s.sisa_porsi, 0) > 0
                                THEN s.sisa_porsi * p.harga_jual ELSE 0 END), 0) AS nilai_stok
                        ');

                    return [
                        'total' => (int) $a->total,
                        'aktif' => (int) $a->aktif,
                        'habis' => (int) $a->habis,
                        'merugi' => (int) $a->merugi,
                        'margin_rata' => (float) $a->margin_rata,
                        'nilai_stok' => (float) $a->nilai_stok,
                    ];
                },
                keyColumn: 'p.id_produk',
                mapRow: fn ($rows) => $rows->map(function ($r) {
                    $margin = $r->margin_persen === null ? null : (float) $r->margin_persen;
                    $sisa = $r->sisa_porsi === null ? null : (int) $r->sisa_porsi;

                    return [
                        'kode' => '<span class="pos-cell-code">'.e($r->kode).'</span>',
                        'nama' => '<span class="pos-cell-title">'.e($r->nama).'</span>'
                            .'<div class="pos-cell-sub">'.e($r->kategori_nama ?: 'Tanpa kategori').'</div>',
                        'harga' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->harga_outlet ?? $r->harga_jual)).'</span>'
                            .($r->harga_online ? '<div class="pos-cell-sub">Online '.e(Angka::rupiah($r->harga_online)).'</div>' : ''),
                        'hpp' => $r->hpp === null
                            ? '<span class="text-[var(--fg-subtle)]">Belum ada resep</span>'
                            : '<span class="pos-cell-money">'.e(Angka::rupiah($r->hpp)).'</span>',
                        'margin' => $margin === null
                            ? '<span class="text-[var(--fg-subtle)]">—</span>'
                            : '<span class="pos-badge pos-badge-'.($margin < 0 ? 'negative' : ($margin < 30 ? 'caution' : 'positive')).'">'
                                .e(number_format($margin, 1, ',', '.')).'%</span>',
                        'sisa' => $sisa === null
                            ? '<span class="text-[var(--fg-subtle)]">—</span>'
                            : '<span class="pos-cell-money'.($sisa <= 0 ? ' text-[var(--negative-700)]' : '').'">'
                                .e(Angka::angka($sisa)).' porsi</span>',
                        'status' => '<span class="pos-badge pos-badge-'.($r->aktif ? 'positive' : 'neutral').'">'
                            .'<i class="pos-badge-dot" aria-hidden="true"></i>'.($r->aktif ? 'Aktif' : 'Nonaktif').'</span>',
                        'aksi' => '<div class="pos-row-actions">'
                            .'<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.produk.resep', $r->id_produk).'" title="Kelola resep">'
                            .'<i class="fa-solid fa-book-open" aria-hidden="true"></i></a>'
                            .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-foto-produk=\''
                            .json_encode([
                                'id' => (int) $r->id_produk,
                                'nama' => $r->nama,
                                'foto' => $r->foto,
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Kelola foto">'
                            .'<i class="fa-solid fa-image" aria-hidden="true"></i></button>'
                            .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-produk=\''
                            .json_encode([
                                'id' => (int) $r->id_produk,
                                'kode' => $r->kode,
                                'nama' => $r->nama,
                                'kategori_id' => $r->kategori_id,
                                'jenis' => $r->jenis,
                                'harga_jual' => (float) $r->harga_jual,
                                'harga_online' => (float) $r->harga_online,
                                'aktif' => (int) $r->aktif,
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Edit menu">'
                            .'<i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                            .'</div>',
                    ];
                })->all(),
            );
        });
    }

    public function store(Request $request)
    {
        // Support dynamic category creation on the fly
        if ($request->filled('kategori_nama_baru')) {
            $katBaru = KategoriProduk::firstOrCreate(
                ['nama' => trim($request->kategori_nama_baru)],
                ['urutan' => KategoriProduk::max('urutan') + 1]
            );
            $request->merge(['kategori_id' => $katBaru->id]);
        }

        // If kategori_id is missing or table is empty, auto-create default category
        if (! $request->filled('kategori_id')) {
            $defaultKat = KategoriProduk::firstOrCreate(['nama' => 'Makanan'], ['urutan' => 1]);
            $request->merge(['kategori_id' => $defaultKat->id]);
        }

        if ($request->has('harga_jual')) {
            $request->merge(['harga_jual' => $this->cleanNumber($request->harga_jual)]);
        }
        if ($request->filled('harga_online')) {
            $request->merge(['harga_online' => $this->cleanNumber($request->harga_online)]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'kode' => 'required|string|max:20|unique:produk,kode',
            'kategori_id' => 'required|exists:kategori_produk,id',
            'jenis' => 'required|in:racikan,beli_jadi,paket',
            'harga_jual' => 'required|numeric|min:0',
            'harga_online' => 'nullable|numeric|min:0',
            'urutan' => 'nullable|integer',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $validated['aktif'] = true;
        $validated['harga_online'] = $validated['harga_online'] ?? $validated['harga_jual'];

        DB::transaction(function () use ($validated, $request) {
            $produk = Produk::create($validated);

            if ($request->hasFile('foto')) {
                $path = FotoProduk::simpan($request->file('foto'), $produk->id_produk);
                if ($path !== null) {
                    $produk->update(['foto' => $path]);
                }
            }

            // Buat produk_outlet untuk setiap outlet aktif
            $outlets = Outlet::where('aktif', true)->get();
            foreach ($outlets as $ot) {
                ProdukOutlet::create([
                    'outlet_id' => $ot->id,
                    'produk_id' => $produk->id_produk,
                    'harga_jual' => $produk->harga_jual,
                    'harga_online' => $produk->harga_online,
                    'tersedia' => true,
                    'habis_manual' => false,
                ]);
            }
        });

        return redirect()->route('web.produk.index')->with('sukses', 'Menu berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $produk = Produk::findOrFail($id);

        if ($request->has('harga_jual')) {
            $request->merge(['harga_jual' => $this->cleanNumber($request->harga_jual)]);
        }
        if ($request->filled('harga_online')) {
            $request->merge(['harga_online' => $this->cleanNumber($request->harga_online)]);
        }

        if (! $request->filled('kategori_id')) {
            $defaultKat = KategoriProduk::firstOrCreate(['nama' => 'Makanan'], ['urutan' => 1]);
            $request->merge(['kategori_id' => $defaultKat->id]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'kode' => 'nullable|string|max:20|unique:produk,kode,'.$produk->id_produk.',id_produk',
            'kategori_id' => 'required|exists:kategori_produk,id',
            'jenis' => 'required|in:racikan,beli_jadi,paket',
            'harga_jual' => 'required|numeric|min:0',
            'harga_online' => 'nullable|numeric|min:0',
            'aktif' => 'nullable',
        ]);

        if (empty($validated['kode'])) {
            unset($validated['kode']);
        }

        $validated['aktif'] = $request->has('aktif') && ($request->aktif == '1' || $request->aktif === true || $request->aktif === 'on');
        $validated['harga_online'] = $validated['harga_online'] ?? $validated['harga_jual'];

        $hargaLama = (float) $produk->harga_jual;
        $hargaOnlineLama = (float) $produk->harga_online;

        $produk->update($validated);

        if ($request->boolean('terapkan_semua_outlet')) {
            ProdukOutlet::where('produk_id', $produk->id_produk)->update([
                'harga_jual' => $produk->harga_jual,
                'harga_online' => $produk->harga_online,
            ]);
        } else {
            // Pertahankan harga kustom outlet yang sudah berbeda dari harga master lama.
            ProdukOutlet::where('produk_id', $produk->id_produk)
                ->where('harga_jual', $hargaLama)
                ->update(['harga_jual' => $produk->harga_jual]);
            ProdukOutlet::where('produk_id', $produk->id_produk)
                ->where('harga_online', $hargaOnlineLama)
                ->update(['harga_online' => $produk->harga_online]);
        }

        return redirect()->route('web.produk.index')->with('sukses', 'Menu berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $produk = Produk::findOrFail($id);

        // Cek apakah produk memiliki riwayat transaksi di pesanan_item
        $hasTransactions = DB::table('pesanan_item')->where('produk_id', $id)->exists();

        if ($hasTransactions) {
            $produk->update(['aktif' => false]);
            ProdukOutlet::where('produk_id', $id)->update(['tersedia' => false]);

            return redirect()->route('web.produk.index')
                ->with('sukses', 'Menu memiliki riwayat penjualan transaksi. Status menu telah dinonaktifkan.');
        }

        FotoProduk::hapus($produk->foto);

        DB::transaction(function () use ($produk, $id) {
            ResepProduk::where('produk_id', $id)->delete();
            ProdukOutlet::where('produk_id', $id)->delete();

            // Hapus grup opsi & opsi
            $grupIds = GrupOpsi::where('produk_id', $id)->pluck('id');
            if ($grupIds->isNotEmpty()) {
                $opsiIds = OpsiProduk::whereIn('grup_id', $grupIds)->pluck('id');
                if ($opsiIds->isNotEmpty()) {
                    OpsiBahan::whereIn('opsi_id', $opsiIds)->delete();
                    OpsiProduk::whereIn('id', $opsiIds)->delete();
                }
                GrupOpsi::whereIn('id', $grupIds)->delete();
            }

            $produk->delete();
        });

        return redirect()->route('web.produk.index')->with('sukses', 'Menu berhasil dihapus permanen.');
    }

    /**
     * Kelola foto produk dari modal khusus (POST /produk/{id}/foto).
     *
     * Foto sengaja bukan bagian dari form Edit: form itu dikirim lewat
     * pemetaan row-action bersama dan tidak enctype multipart; alur foto
     * butuh aksi atomik sendiri — pasang, ganti, atau buang — lengkap dengan
     * jejak audit dan penghapusan berkas lama dari disk.
     */
    public function fotoStore(Request $request, $id)
    {
        $produk = Produk::findOrFail($id);

        $validated = $request->validate([
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'hapus' => 'nullable',
        ], [], ['foto' => 'foto']);

        $lama = $produk->foto;

        if ($request->boolean('hapus') && ! $request->hasFile('foto')) {
            $produk->update(['foto' => null]);
            FotoProduk::hapus($lama);
            JejakAudit::catat('foto hapus', 'produk', $produk->id_produk, 'Foto menu "'.$produk->nama.'" dihapus');

            return back()->with('sukses', 'Foto menu dihapus.');
        }

        if (! $request->hasFile('foto')) {
            return back()->with('error', 'Pilih berkas foto dulu, atau centang hapus foto.');
        }

        $path = FotoProduk::simpan($request->file('foto'), $produk->id_produk);
        if ($path === null) {
            return back()->with('error', 'Berkas gambar tidak bisa diproses. Coba foto lain.');
        }

        $produk->update(['foto' => $path]);
        FotoProduk::hapus($lama);
        JejakAudit::catat('foto ubah', 'produk', $produk->id_produk, 'Foto menu "'.$produk->nama.'" diperbarui');

        return back()->with('sukses', 'Foto menu tersimpan.');
    }

    public function storeKategori(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:50|unique:kategori_produk,nama',
            'urutan' => 'nullable|integer',
        ]);

        $validated['urutan'] = $validated['urutan'] ?? (KategoriProduk::max('urutan') + 1);

        KategoriProduk::create($validated);

        return back()->with('sukses', 'Kategori baru berhasil ditambahkan.');
    }

    public function updateKategori(Request $request, $id)
    {
        $kategori = KategoriProduk::findOrFail($id);

        $validated = $request->validate([
            'nama' => 'required|string|max:50|unique:kategori_produk,nama,'.$id,
            'urutan' => 'nullable|integer',
        ]);

        $kategori->update($validated);

        return back()->with('sukses', 'Kategori berhasil diperbarui.');
    }

    public function destroyKategori($id)
    {
        $hasProduk = Produk::where('kategori_id', $id)->exists();

        if ($hasProduk) {
            return back()->with('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh produk menu.');
        }

        KategoriProduk::where('id', $id)->delete();

        return back()->with('sukses', 'Kategori berhasil dihapus.');
    }

    public function resepIndex($id)
    {
        $produk = Produk::with([
            'kategori',
            'resep.bahan',
            'grupOpsi.opsi.bahan.bahan',
            'komponenPaket.komponen.kategori',
            'produkOutlet.outlet',
        ])->findOrFail($id);
        $bahanList = Bahan::where('aktif', true)->orderBy('nama_bahan')->get();
        $pilihanProduk = Produk::where('aktif', true)->where('id_produk', '!=', $id)->orderBy('nama')->get();
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        $hppItem = DB::table('v_hpp_produk')->where('produk_id', $id)->first();

        return view('menu.resep', compact('produk', 'bahanList', 'pilihanProduk', 'outlets', 'hppItem'));
    }

    public function resepStore(Request $request, $id)
    {
        $validated = $request->validate([
            'bahan_id' => 'required|exists:bahan,id_bahan',
            'jumlah' => 'required|numeric|min:0.001',
            'wajib' => 'required|boolean',
            'berlaku_untuk' => 'required|in:semua,makan_di_tempat,bungkus',
            'catatan' => 'nullable|string|max:100',
        ]);

        ResepProduk::updateOrCreate(
            ['produk_id' => $id, 'bahan_id' => $validated['bahan_id']],
            $validated
        );

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Resep bahan berhasil disimpan.');
    }

    public function resepDestroy($id, $bahanId)
    {
        ResepProduk::where('produk_id', $id)->where('bahan_id', $bahanId)->delete();

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Bahan berhasil dihapus dari resep.');
    }

    public function storeGrupOpsi(Request $request, $id)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:50',
            'tipe' => 'required|in:pilih_satu,tambahan',
            'wajib_pilih' => 'nullable|boolean',
            'urutan' => 'nullable|integer',
        ]);

        GrupOpsi::create([
            'produk_id' => $id,
            'nama' => $validated['nama'],
            'tipe' => $validated['tipe'],
            'wajib_pilih' => $request->has('wajib_pilih'),
            'urutan' => $validated['urutan'] ?? 1,
            'aktif' => true,
        ]);

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Grup opsi baru berhasil ditambahkan.');
    }

    public function updateGrupOpsi(Request $request, $id, $grupId)
    {
        // Grup dicari lewat produk induknya, bukan hanya id-nya: tanpa itu,
        // alamat /produk/1/grup-opsi/9 bisa mengubah grup milik menu lain.
        $grup = GrupOpsi::where('produk_id', $id)->where('id', $grupId)->firstOrFail();

        $validated = $request->validate([
            'nama' => 'required|string|max:60',
            'tipe' => 'required|in:pilih_satu,tambahan',
            'wajib_pilih' => 'nullable|boolean',
            'urutan' => 'nullable|integer|min:0',
            'aktif' => 'nullable|boolean',
        ]);

        $grup->update([
            'nama' => $validated['nama'],
            'tipe' => $validated['tipe'],
            'wajib_pilih' => $request->boolean('wajib_pilih'),
            'urutan' => $validated['urutan'] ?? $grup->urutan,
            'aktif' => $request->boolean('aktif'),
        ]);

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Grup varian berhasil diperbarui.');
    }

    public function destroyGrupOpsi($id, $grupId)
    {
        GrupOpsi::where('produk_id', $id)->where('id', $grupId)->delete();

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Grup opsi berhasil dihapus.');
    }

    public function storeOpsi(Request $request, $id, $grupId)
    {
        if (empty($request->bahan_id)) {
            $request->merge(['bahan_id' => null]);
        }
        if ($request->filled('harga_tambah')) {
            $request->merge(['harga_tambah' => $this->cleanNumber($request->harga_tambah)]);
        }
        if ($request->filled('jumlah_bahan')) {
            $request->merge(['jumlah_bahan' => $this->cleanDecimal($request->jumlah_bahan)]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:50',
            'harga_tambah' => 'nullable|numeric|min:0',
            'urutan' => 'nullable|integer',
            'bahan_id' => 'nullable|exists:bahan,id_bahan',
            'jumlah_bahan' => 'nullable|numeric|min:0.001',
        ]);

        DB::transaction(function () use ($grupId, $validated) {
            $opsi = OpsiProduk::create([
                'grup_id' => $grupId,
                'nama' => $validated['nama'],
                'harga_tambah' => $validated['harga_tambah'] ?? 0,
                'urutan' => $validated['urutan'] ?? 1,
                'aktif' => true,
            ]);

            if (! empty($validated['bahan_id']) && ! empty($validated['jumlah_bahan'])) {
                OpsiBahan::create([
                    'opsi_id' => $opsi->id,
                    'bahan_id' => $validated['bahan_id'],
                    'jumlah' => $validated['jumlah_bahan'],
                ]);
            }
        });

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Pilihan opsi / varian berhasil ditambahkan.');
    }

    /**
     * Ubah pilihan opsi / varian (nama, harga tambahan, urutan, aktif).
     *
     * Sebelumnya tidak ada: salah ketik nama varian atau salah harga meantuk
     * menghapus opsi — yang ikut menghapus OpsiBahan attached-nya.
     */
    public function updateOpsi(Request $request, $id, $opsiId)
    {
        // Opsi dicari lewat grup milik produk di alamat, supaya id opsi menu
        // lain tidak bisa diubah dari halaman resep menu ini.
        $grupIds = GrupOpsi::where('produk_id', $id)->pluck('id');
        $opsi = OpsiProduk::whereIn('grup_id', $grupIds)->findOrFail($opsiId);

        if ($request->filled('harga_tambah')) {
            $request->merge(['harga_tambah' => $this->cleanNumber($request->harga_tambah)]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:50',
            'harga_tambah' => 'nullable|numeric|min:0',
            'urutan' => 'nullable|integer',
            'aktif' => 'nullable|boolean',
        ]);

        $opsi->update([
            'nama' => $validated['nama'],
            'harga_tambah' => $validated['harga_tambah'] ?? $opsi->harga_tambah,
            'urutan' => $validated['urutan'] ?? $opsi->urutan,
            'aktif' => $request->boolean('aktif'),
        ]);

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Pilihan opsi berhasil diperbarui.');
    }

    public function destroyOpsi($id, $opsiId)
    {
        $grupIds = GrupOpsi::where('produk_id', $id)->pluck('id');
        $opsi = OpsiProduk::whereIn('grup_id', $grupIds)->findOrFail($opsiId);

        // OpsiBahan ikut terhapus lewat ON DELETE CASCADE dari opsi_produk.
        $opsi->delete();

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Pilihan opsi berhasil dihapus.');
    }

    /**
     * Tambah bahan pemakaian ke sebuah opsi (multi-bahan per opsi).
     * DB opsi_bahan PK (opsi_id, bahan_id) memang dirancang multi-baris.
     */
    public function storeOpsiBahan(Request $request, $id, $opsiId)
    {
        $grupIds = GrupOpsi::where('produk_id', $id)->pluck('id');
        $opsi = OpsiProduk::whereIn('grup_id', $grupIds)->findOrFail($opsiId);

        $validated = $request->validate([
            'bahan_id' => 'required|exists:bahan,id_bahan',
            'jumlah' => 'required|numeric|min:0.001',
        ]);

        OpsiBahan::updateOrCreate(
            ['opsi_id' => $opsi->id, 'bahan_id' => $validated['bahan_id']],
            ['jumlah' => $validated['jumlah']]
        );

        return redirect()->route('web.produk.resep', $id)->with('sukses', "Bahan {$opsi->nama} berhasil disimpan.");
    }

    public function destroyOpsiBahan($id, $opsiId, $bahanId)
    {
        $grupIds = GrupOpsi::where('produk_id', $id)->pluck('id');
        $opsi = OpsiProduk::whereIn('grup_id', $grupIds)->findOrFail($opsiId);

        OpsiBahan::where('opsi_id', $opsi->id)->where('bahan_id', $bahanId)->delete();

        return redirect()->route('web.produk.resep', $id)->with('sukses', "Bahan dihapus dari opsi {$opsi->nama}.");
    }

    public function updateOutletPricing(Request $request, $id, $outletId)
    {
        if ($request->has('harga_jual')) {
            $request->merge(['harga_jual' => $this->cleanNumber($request->harga_jual)]);
        }
        if ($request->filled('harga_online')) {
            $request->merge(['harga_online' => $this->cleanNumber($request->harga_online)]);
        }

        $validated = $request->validate([
            'harga_jual' => 'required|numeric|min:0',
            'harga_online' => 'nullable|numeric|min:0',
            'tersedia' => 'nullable',
            'habis_manual' => 'nullable',
        ]);

        $validated['tersedia'] = $request->has('tersedia') && ($request->tersedia == '1' || $request->tersedia === true || $request->tersedia === 'on');
        $validated['habis_manual'] = $request->has('habis_manual') && ($request->habis_manual == '1' || $request->habis_manual === true || $request->habis_manual === 'on');
        $validated['harga_online'] = $validated['harga_online'] ?? $validated['harga_jual'];

        $exists = ProdukOutlet::where('produk_id', $id)->where('outlet_id', $outletId)->exists();
        if ($exists) {
            ProdukOutlet::where('produk_id', $id)->where('outlet_id', $outletId)->update([
                'harga_jual' => $validated['harga_jual'],
                'harga_online' => $validated['harga_online'],
                'tersedia' => $validated['tersedia'],
                'habis_manual' => $validated['habis_manual'],
            ]);
        } else {
            ProdukOutlet::create([
                'produk_id' => $id,
                'outlet_id' => $outletId,
                'harga_jual' => $validated['harga_jual'],
                'harga_online' => $validated['harga_online'],
                'tersedia' => $validated['tersedia'],
                'habis_manual' => $validated['habis_manual'],
            ]);
        }

        return back()->with('sukses', 'Harga & ketersediaan menu di outlet berhasil diperbarui.');
    }

    public function storeKomponenPaket(Request $request, $id)
    {
        $request->validate([
            'produk_id' => 'required|exists:produk,id_produk',
            'jumlah' => 'required|numeric|min:0.01',
        ]);

        if ((int) $request->produk_id === (int) $id) {
            return back()->with('error', 'Produk tidak bisa menjadi komponen dari dirinya sendiri.');
        }

        KomponenPaket::updateOrCreate(
            ['paket_id' => $id, 'produk_id' => $request->produk_id],
            ['jumlah' => $request->jumlah]
        );

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Menu berhasil ditambahkan ke dalam paket.');
    }

    public function destroyKomponenPaket($id, $komponenId)
    {
        KomponenPaket::where('paket_id', $id)
            ->where('produk_id', $komponenId)
            ->delete();

        return redirect()->route('web.produk.resep', $id)->with('sukses', 'Komponen paket berhasil dihapus.');
    }
}
