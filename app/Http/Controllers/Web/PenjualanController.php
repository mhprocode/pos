<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\KategoriProduk;
use App\Models\Member;
use App\Models\MetodeBayar;
use App\Models\OpsiProduk;
use App\Models\Outlet;
use App\Models\Pesanan;
use App\Models\PesananItem;
use App\Models\PesananItemOpsi;
use App\Models\PesananItemTanpa;
use App\Models\Produk;
use App\Models\Promo;
use App\Models\Shift;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\Diskon;
use App\Support\GerbangPos;
use App\Support\JejakAudit;
use App\Support\ServerTable;
use App\Support\TanggalBisnis;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PenjualanController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    public function posIndex(Request $request)
    {
        $user = auth()->user();
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        // Authorization: user hanya boleh mengakses outlet milik sendiri atau semua jika admin/owner
        $requestedOutletId = $request->query('outlet_id');
        if ($requestedOutletId && ! $user->canAccessOutlet((int) $requestedOutletId)) {
            $fallback = $user->isKasir() ? route('web.pos.index') : route('web.dashboard');

            return redirect()->to($fallback)->with('error', 'Anda tidak memiliki akses ke outlet tersebut.');
        }
        $selectedOutletId = $requestedOutletId
            ?? $user->outlet_id
            ?? ($outlets->first()->id ?? 1);

        $shifts = Shift::where('outlet_id', $selectedOutletId)->where('aktif', true)->get();
        $selectedShiftId = $request->query('shift_id', $shifts->first()->id ?? null);

        $kategoriList = KategoriProduk::orderBy('urutan')->get();

        $produkList = Produk::with(['kategori', 'grupOpsi.opsi', 'resep.bahan'])
            ->where('aktif', true)
            ->orderBy('urutan')
            ->get();

        $stokProduk = DB::table('v_stok_produk')
            ->where('outlet_id', $selectedOutletId)
            ->get()
            ->keyBy('produk_id');

        $penghambatProduk = DB::table('v_bahan_penghambat')
            ->where('outlet_id', $selectedOutletId)
            ->pluck('nama_bahan', 'produk_id');

        $metodeBayarList = MetodeBayar::where('aktif', true)->orderBy('id')->get();

        // Cek sesi kas shift aktif
        $kasShiftAktif = DB::table('v_kas_shift')
            ->where('outlet_id', $selectedOutletId)
            ->whereNull('kas_fisik')
            ->orderByDesc('id')
            ->first();

        $diskon = Diskon::ringkas();
        $members = Member::where('aktif', true)->orderBy('nama')->limit(200)->get(['id', 'nama', 'no_telepon']);
        $gerbangPos = GerbangPos::periksa($user, (int) $selectedOutletId);

        return view('penjualan.pos', compact(
            'outlets',
            'selectedOutletId',
            'shifts',
            'selectedShiftId',
            'kategoriList',
            'produkList',
            'stokProduk',
            'penghambatProduk',
            'metodeBayarList',
            'kasShiftAktif',
            'diskon',
            'members',
            'gerbangPos'
        ) + [
            'diskonMaks' => Angka::angka($diskon['maks']),
            'diskonAmbang' => Angka::angka($diskon['ambang']),
        ]);
    }

    public function posBayar(Request $request)
    {
        $this->bersihkanNominal($request);

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'shift_id' => 'required|exists:shift,id',
            // Kunci idempotensi dari kasir: jaringan putus lalu tombol ditekan
            // ulang tidak boleh membuat struk kedua dan memotong stok dua kali.
            'kunci_unik' => 'nullable|uuid',
            'jenis_pesanan' => 'required|in:makan_di_tempat,bungkus,online',
            'platform_online' => 'nullable|string|max:30',
            'potongan_platform' => 'nullable|numeric|min:0|max:100000000',
            'member_id' => 'nullable|integer|exists:member,id',
            'promo_kode' => 'nullable|string|max:30',
            'nama_pelanggan' => 'nullable|string|max:100',
            'no_telepon_pelanggan' => 'nullable|string|max:20',
            'metode_bayar_id' => 'required|exists:metode_bayar,id',
            'uang_diterima' => 'nullable|numeric|min:0',
            // Diskon tidak lagi bebas: plafon, ambang alasan, dan siapa yang
            // boleh memberi diskon di atas plafon dicek di App\Support\Diskon
            // setelah subtotal benar-benar diketahui.
            'diskon' => 'nullable|numeric|min:0',
            'diskon_alasan' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:100',
            'items.*.produk_id' => 'required|exists:produk,id_produk',
            'items.*.jumlah' => 'required|numeric|min:1|max:1000',
            'items.*.opsi_ids' => 'nullable|array|max:20',
            'items.*.opsi_ids.*' => 'integer|exists:opsi_produk,id',
            'items.*.tanpa_bahan_ids' => 'nullable|array|max:20',
            'items.*.tanpa_bahan_ids.*' => 'integer|exists:bahan,id_bahan',
            'items.*.catatan' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $outletId = (int) $validated['outlet_id'];
        $pesanan = null;

        if (! $user->canAccessOutlet($outletId)) {
            return $this->posGagal($request, 'Anda tidak memiliki akses transaksi untuk outlet ini.');
        }

        $gerbangPos = GerbangPos::periksa($user, $outletId);
        if (! $gerbangPos['lolos']) {
            return $this->posGagal($request, $gerbangPos['pesan']);
        }

        // Shift harus benar-benar milik outlet yang dipilih. Tanpa cek ini,
        // transaksi outlet A bisa tercatat pada shift outlet B — laporan omzet
        // per shift jadi kacau dan kas laci tidak ketemu saat ditutup.
        if (! Shift::where('id', $validated['shift_id'])->where('outlet_id', $outletId)->where('aktif', true)->exists()) {
            return $this->posGagal($request, 'Shift tidak terdaftar pada outlet ini. Pilih shift yang benar dulu.');
        }

        if (! MetodeBayar::where('id', $validated['metode_bayar_id'])->where('aktif', true)->exists()) {
            return $this->posGagal($request, 'Metode bayar tidak tersedia atau sudah dinonaktifkan.');
        }

        $kunci = $validated['kunci_unik'] ?? null;

        // Sisa percobaan sebelumnya yang gagal di tengah jalan (masih draf,
        // belum ada uang masuk dan belum ada stok bergerak) dibersihkan dulu
        // supaya kunci yang sama bisa dicoba lagi tanpa menabrak UNIQUE.
        $this->bersihkanDrafKunci($kunci);

        // Kirim ulang dengan kunci yang sama = pembayaran yang sama, bukan
        // penjualan kedua. Kasir melihat struk yang sama seperti tadi.
        if ($sudahDibayar = $this->pesananSudahDibayar($kunci)) {
            return $this->posBerhasil($request, $sudahDibayar, true);
        }

        // Ketersediaan & kecukupan stok diperiksa di server, bukan hanya di
        // layar kasir: permintaan bisa datang dari ketikan langsung di alamat
        // halaman, dan stok bisa berubah sejak layar dibuka.
        $masalahStok = $this->periksaKetersediaan($outletId, $validated['items'], $validated['jenis_pesanan']);
        if ($masalahStok !== null) {
            return $this->posGagal($request, $masalahStok);
        }

        try {
            // 1. Generate nomor struk via SP sp_nomor_struk
            DB::statement('CALL sp_nomor_struk(?, @no_struk)', [$outletId]);
            $noStruk = DB::scalar('SELECT @no_struk');

            // 2. Simpan header pesanan (draft)
            $member = ! empty($validated['member_id'])
                ? Member::where('aktif', true)->find($validated['member_id'])
                : null;
            $pesanan = Pesanan::create([
                'outlet_id' => $outletId,
                'no_struk' => $noStruk,
                'kunci_unik' => $validated['kunci_unik'] ?? null,
                'shift_id' => $validated['shift_id'],
                'kasir_id' => $user->id,
                'jenis_pesanan' => $validated['jenis_pesanan'],
                'platform_online' => $validated['jenis_pesanan'] === 'online'
                    ? ($validated['platform_online'] ?? null)
                    : null,
                'potongan_platform' => $validated['jenis_pesanan'] === 'online'
                    ? (float) ($validated['potongan_platform'] ?? 0)
                    : 0,
                // `nama_pelanggan` nullable, jadi kuncinya boleh tidak ada
                // sama sekali. Akses tanpa `??` meledak dengan "Undefined array
                // key" tepat di tengah pembayaran.
                'nama_pelanggan' => $member?->nama ?? (($validated['nama_pelanggan'] ?? null) ?: 'Pelanggan Walk-in'),
                'no_telepon_pelanggan' => $member?->no_telepon ?? ($validated['no_telepon_pelanggan'] ?? null),
                'member_id' => $member?->id,
                'promo_kode' => ! empty($validated['promo_kode']) ? strtoupper(trim($validated['promo_kode'])) : null,
                'catatan' => $validated['catatan'] ?? null,
                // Diskon sementara nol: subtotal baru diketahui setelah item
                // masuk dan sp_hitung_total_pesanan dipanggil, dan aturan
                // diskon dihitung terhadap subtotal itu.
                'diskon' => 0,
                'status' => 'draft',
            ]);

            $stokProduk = DB::table('v_stok_produk')
                ->where('outlet_id', $outletId)
                ->get()
                ->keyBy('produk_id');

            // 3. Masukkan item pesanan
            foreach ($validated['items'] as $itemData) {
                $produk = Produk::find($itemData['produk_id']);
                $stokRow = $stokProduk->get($produk->id_produk);

                $hargaSatuan = ($validated['jenis_pesanan'] === 'online' && ! empty($stokRow->harga_online))
                    ? $stokRow->harga_online
                    : ($stokRow->harga_jual ?? $produk->harga_jual);

                $pesananItem = PesananItem::create([
                    'pesanan_id' => $pesanan->id,
                    'produk_id' => $produk->id_produk,
                    'nama_produk' => $produk->nama,
                    'harga_satuan' => $hargaSatuan,
                    'harga_opsi' => 0,
                    'jumlah' => $itemData['jumlah'],
                    'subtotal' => 0, // dihitung SP
                    'catatan' => $itemData['catatan'] ?? null,
                ]);

                // Simpan opsi varian
                if (! empty($itemData['opsi_ids'])) {
                    $opsiList = OpsiProduk::whereIn('id', $itemData['opsi_ids'])->get();
                    foreach ($opsiList as $op) {
                        PesananItemOpsi::create([
                            'pesanan_item_id' => $pesananItem->id,
                            'opsi_id' => $op->id,
                            'nama_opsi' => $op->nama,
                            'harga_tambah' => $op->harga_tambah,
                        ]);
                    }
                }

                // Simpan bahan tanpa
                if (! empty($itemData['tanpa_bahan_ids'])) {
                    foreach ($itemData['tanpa_bahan_ids'] as $bahanId) {
                        PesananItemTanpa::create([
                            'pesanan_item_id' => $pesananItem->id,
                            'bahan_id' => $bahanId,
                        ]);
                    }
                }
            }

            // 4. Hitung subtotal dulu supaya aturan diskon punya angka untuk
            //    dibandingkan. Panggilan kedua di bawah menerapkan diskonnya.
            //    Promo digabung ke diskon manual lalu tetap dicek plafon.
            DB::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            $pesanan->refresh();

            $diskonPromo = $this->diskonPromo($pesanan, $validated['promo_kode'] ?? null);
            if (is_string($diskonPromo)) {
                $this->buangDraf($pesanan);

                return $this->posGagal($request, $diskonPromo);
            }
            $diskonManual = Diskon::proses(
                (float) ($validated['diskon'] ?? 0),
                (float) $pesanan->subtotal,
                $validated['diskon_alasan'] ?? null,
                $user,
            );
            $diskon = Diskon::gabungPromo(
                $diskonManual,
                (float) $diskonPromo['nominal'],
                $diskonPromo['kode'],
                (float) $pesanan->subtotal,
            );

            $pesanan->update($diskon);

            if ($diskon['diskon'] > 0) {
                JejakAudit::catat(
                    'diskon.pemberian',
                    'pesanan',
                    $pesanan->id,
                    sprintf(
                        'Diskon %s dari subtotal %s (%s%%)%s',
                        Angka::rupiah($diskon['diskon']),
                        Angka::rupiah($pesanan->subtotal),
                        rtrim(rtrim(number_format($diskon['diskon_persen'], 2, ',', '.'), '0'), ','),
                        $diskon['diskon_disetujui_oleh'] ? ' — disetujui owner, di atas plafon' : ''
                    ),
                    [],
                    $diskon,
                    ['diskon', 'diskon_persen', 'diskon_alasan', 'diskon_oleh', 'diskon_disetujui_oleh']
                );
            }

            DB::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);

            // 5. Eksekusi pembayaran via SP sp_bayar_pesanan (mengelola transaksi MySQL sendiri)
            $uangDiterima = $validated['uang_diterima'] ?? 0;
            DB::statement('CALL sp_bayar_pesanan(?, ?, ?, ?)', [
                $pesanan->id,
                $validated['metode_bayar_id'],
                $uangDiterima,
                $user->id,
            ]);

            $pesanan->refresh();
            $this->tambahPoinMember($pesanan);

            return $this->posBerhasil($request, $pesanan);
        } catch (ValidationException $e) {
            // Aturan diskon menolak dengan pesan yang bisa dibaca kasir ("diskon
            // 30% melewati batas 10%"). Tanpa cabang khusus, pesan itu
            // tertelan penangan galat umum dan kasir hanya melihat galat
            // database yang tidak ada kaitannya dengan apa yang dia lakukan.
            //
            // Draf pesanan di atas tetap harus dibuang. Kalau tidak, setiap
            // diskon yang ditolak menyisakan pesanan status "draft" beserta
            // nomornya pada penomoran struk — kasir lalu melihat transaksi
            // yang tidak pernah dibayar di daftar pesanan, dan nomor struk
            // berikutnya meloncat.
            $this->buangDraf($pesanan);

            return $this->posGagal($request, (string) collect($e->errors())->flatten()->first());
        } catch (\Exception $e) {
            Log::error('POS Checkout Error: '.$e->getMessage());

            // Balapan kunci unik: dua permintaan identik masuk hampir
            // bersamaan dan salah satunya kalah cepat. Yang kalah bukan gagal —
            // transaksinya memang sudah tercatat, jadi kembalikan struk yang ada.
            if ($sudahDibayar = $this->pesananSudahDibayar($kunci)) {
                return $this->posBerhasil($request, $sudahDibayar, true);
            }

            $this->buangDraf($pesanan);

            return $this->posGagal($request, $this->dbProc->mapErrorMessage($e));
        }
    }

    /**
     * Buang pesanan draf yang gagal dibayar beserta itemnya.
     *
     * Pesanan yang belum dibayar tidak mengubah stok, jadi menghapus
     * headernya tidak mengubah apa pun di buku besar. Kegagalan menghapus
     * tidak boleh menutup pesan aslinya untuk kasir — makanya galatnya
     * ditelan, tapi dicatat ke log supaya tidak hilang tanpa jejak.
     */
    private function buangDraf(?Pesanan $pesanan): void
    {
        if (! $pesanan || ! $pesanan->exists || $pesanan->status !== 'draft') {
            return;
        }

        try {
            PesananItem::where('pesanan_id', $pesanan->id)->delete();
            $pesanan->delete();
        } catch (\Exception $e) {
            Log::warning('Gagal membuang pesanan draf '.$pesanan->id.': '.$e->getMessage());
        }
    }

    /**
     * Diskon promo dari kode: kembalikan string pesan galat bila kode
     * tidak valid, atau array nominal+kode bila sah / tidak ada promo.
     *
     * @return array{nominal:float,kode:?string}|string
     */
    private function diskonPromo(Pesanan $pesanan, ?string $kode): array|string
    {
        $kode = strtoupper(trim((string) ($kode ?? '')));
        if ($kode === '') {
            return ['nominal' => 0, 'kode' => null];
        }
        $promo = Promo::where('kode', $kode)->first();
        if (! $promo || ! $promo->berlakuPada($pesanan->tanggal?->toDateString() ?? TanggalBisnis::tanggal())) {
            return "Kode promo {$kode} tidak valid atau sudah kedaluwarsa.";
        }
        $nominal = $promo->hitungDiskon((float) $pesanan->subtotal);
        if ($nominal <= 0) {
            return "Promo {$kode} butuh belanja minimal ".Angka::rupiah($promo->min_belanja).'.';
        }

        return ['nominal' => $nominal, 'kode' => $kode];
    }

    /** Tambah poin member: 1 poin per Rp10.000 total belanja. */
    private function tambahPoinMember(Pesanan $pesanan): void
    {
        if (! $pesanan->member_id) {
            return;
        }
        $poin = (int) floor(((float) $pesanan->total) / 10000);
        if ($poin <= 0) {
            return;
        }
        try {
            Member::where('id', $pesanan->member_id)->increment('poin', $poin);
        } catch (\Exception $e) {
            Log::warning('Gagal tambah poin member '.$pesanan->member_id.': '.$e->getMessage());
        }
    }

    /**
     * Jawaban sukses pembayaran POS — JSON untuk layar kasir, redirect untuk
     * formulir biasa. Dipakai juga saat permintaan yang sama dikirim ulang.
     */
    private function posBerhasil(Request $request, Pesanan $pesanan, bool $ulang = false)
    {
        if ($request->wantsJson()) {
            return response()->json([
                'sukses' => true,
                'ulang' => $ulang,
                'pesanan_id' => $pesanan->id,
                'no_struk' => $pesanan->no_struk,
                'total' => (float) $pesanan->total,
                'kembalian' => (float) $pesanan->kembalian,
                'redirect' => route('web.penjualan.show', $pesanan->id),
            ]);
        }

        $pesan = "Transaksi #{$pesanan->no_struk} berhasil diproses! Kembalian: ".Angka::rupiah($pesanan->kembalian);
        if ($ulang) {
            $pesan = "Transaksi #{$pesanan->no_struk} sudah tersimpan sebelumnya — tidak dicatat dua kali.";
        }

        return redirect()->route('web.penjualan.show', $pesanan->id)->with('sukses', $pesan);
    }

    /** Jawaban gagal pembayaran POS dengan bentuk yang sama untuk kedua jalur. */
    private function posGagal(Request $request, string $pesan)
    {
        if ($request->wantsJson()) {
            return response()->json(['sukses' => false, 'pesan' => $pesan], 422);
        }

        return back()->with('error', $pesan)->withInput();
    }

    /** Pesanan yang benar-benar sudah dibayar untuk kunci idempotensi ini. */
    private function pesananSudahDibayar(?string $kunci): ?Pesanan
    {
        if (empty($kunci)) {
            return null;
        }

        return Pesanan::where('kunci_unik', $kunci)->where('status', 'dibayar')->first();
    }

    /**
     * Buang draf tersisa dari percobaan yang gagal (draf tidak pernah
     * menyentuh stok maupun uang, jadi aman dihapus).
     */
    private function bersihkanDrafKunci(?string $kunci): void
    {
        if (empty($kunci)) {
            return;
        }

        $draf = Pesanan::where('kunci_unik', $kunci)->where('status', '!=', 'dibayar')->get();
        foreach ($draf as $pesanan) {
            PesananItem::where('pesanan_id', $pesanan->id)->delete();
            $pesanan->delete();
        }
    }

    /**
     * Cek menu ada di outlet ini, tidak ditandai habis, dan sisa porsinya cukup
     * untuk jenis pesanan yang dipilih.
     *
     * @return string|null pesan untuk kasir, atau null bila semuanya lolos
     */
    private function periksaKetersediaan(int $outletId, array $items, string $jenisPesanan): ?string
    {
        // Satu produk bisa muncul di beberapa baris keranjang (beda topping),
        // jadi jumlahnya digabung dulu sebelum dibandingkan dengan sisa porsi.
        $diminta = [];
        foreach ($items as $baris) {
            $id = (int) $baris['produk_id'];
            $diminta[$id] = ($diminta[$id] ?? 0) + (float) $baris['jumlah'];
        }

        $stok = DB::table('v_stok_produk')
            ->where('outlet_id', $outletId)
            ->whereIn('produk_id', array_keys($diminta))
            ->get()
            ->keyBy('produk_id');

        foreach ($diminta as $produkId => $jumlah) {
            $baris = $stok->get($produkId);

            if (! $baris) {
                $nama = Produk::where('id_produk', $produkId)->value('nama') ?? 'Produk';

                return "Menu {$nama} tidak dijual di outlet ini.";
            }

            if (! $baris->tersedia || $baris->habis_manual) {
                return "Menu {$baris->nama} sedang tidak tersedia di outlet ini.";
            }

            $batas = in_array($jenisPesanan, ['bungkus', 'online'], true)
                ? $baris->sisa_bungkus
                : $baris->sisa_makan_di_tempat;

            if ($batas !== null && (float) $batas <= 0) {
                if ($baris->sisa_porsi === null) {
                    return "Resep menu {$baris->nama} belum lengkap, jadi stoknya tidak bisa dihitung. Lengkapi resep dulu di Menu & Resep.";
                }

                return "Stok bahan untuk {$baris->nama} sudah habis. Tambah stok dulu sebelum menjual.";
            }

            if ($batas !== null && $jumlah > (float) $batas) {
                return "Stok {$baris->nama} hanya tersisa ".rtrim(rtrim(number_format((float) $batas, 3, ',', '.'), '0'), ',')
                    .' porsi untuk pesanan '.Angka::jenisPesanan($jenisPesanan).'.';
            }
        }

        return null;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $outlets = ($user && $user->isKasir())
            ? Outlet::where('id', $user->outlet_id)->get()
            : Outlet::where('aktif', true)->orderBy('nama')->get();
        $metodeList = MetodeBayar::where('aktif', true)->get();
        $jenisList = [
            'makan_di_tempat' => 'Makan di Tempat',
            'bungkus' => 'Bungkus',
            'online' => 'Online',
        ];

        return view('penjualan.index', compact('outlets', 'metodeList', 'jenisList'));
    }

    /**
     * Sumber data tabel transaksi — server-side.
     *
     * `paginate()` memuat seluruh baris ke memori sebelum memotongnya, jadi
     * halaman 1 sama beratnya dengan halaman 900. Riwayat transaksi justru
     * tumbuh tanpa batas, jadi paginasi, pencarian, dan pengurutan semuanya
     * didorong ke MySQL lewat ServerTable.
     */
    public function data(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->pluck('nama', 'id');
        $metode = MetodeBayar::pluck('nama', 'id');

        return ServerTable::respond($request, function () use ($request, $metode) {
            $q = DB::table('pesanan as p')
                ->leftJoin('outlet as o', 'o.id', '=', 'p.outlet_id')
                ->select([
                    'p.id',
                    'p.no_struk',
                    'p.waktu',
                    'p.tanggal',
                    'p.outlet_id',
                    'p.kasir_id',
                    'p.jenis_pesanan',
                    'p.nama_pelanggan',
                    'p.total',
                    'p.status',
                    'p.metode_bayar_id',
                    'p.kembalian',
                    'o.nama as outlet_nama',
                ]);

            // Filter. Nilai divalidasi terhadap daftar yang diizinkan supaya
            // query ini tidak pernah menerima sembarang input mentah.
            $user = auth()->user();
            if ($user && $user->isKasir()) {
                $q->where('p.outlet_id', (int) $user->outlet_id);
            } elseif ($request->filled('outlet_id')) {
                $q->where('p.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('status')) {
                $q->where('p.status', in_array($request->input('status'), ['draft', 'dibayar', 'batal'], true)
                    ? $request->input('status')
                    : 'dibayar');
            }
            if ($request->filled('metode_id')) {
                $q->where('p.metode_bayar_id', (int) $request->input('metode_id'));
            }
            if ($request->filled('jenis')) {
                $q->where('p.jenis_pesanan', in_array($request->input('jenis'), ['makan_di_tempat', 'bungkus', 'online'], true)
                    ? $request->input('jenis')
                    : 'makan_di_tempat');
            }

            if ($request->filled('dari')) {
                $dari = Carbon::parse($request->input('dari'))->startOfDay();
                $q->where('p.waktu', '>=', $dari);
            }
            if ($request->filled('sampai')) {
                $sampai = Carbon::parse($request->input('sampai'))->endOfDay();
                $q->where('p.waktu', '<=', $sampai);
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['p.no_struk', 'p.nama_pelanggan', 'o.nama'],
                orderColumns: [
                    0 => 'p.waktu',
                    1 => 'o.nama',
                    2 => 'p.jenis_pesanan',
                    3 => 'p.total',
                    4 => 'p.status',
                ],
                countersResolver: function (Builder $query) {
                    $agregat = ServerTable::agregat(clone $query, "
                            SUM(CASE WHEN p.status = 'dibayar' THEN 1 ELSE 0 END) AS lunas,
                            COALESCE(SUM(CASE WHEN p.status = 'dibayar' THEN p.total ELSE 0 END), 0) AS omset,
                            SUM(CASE WHEN p.status = 'batal' THEN 1 ELSE 0 END) AS jumlah_batal,
                            COALESCE(SUM(CASE WHEN p.status = 'batal' THEN p.total ELSE 0 END), 0) AS nilai_batal
                        ");

                    $hariIni = ServerTable::agregat(
                        (clone $query)->whereDate('p.tanggal', TanggalBisnis::tanggal()),
                        "
                            SUM(CASE WHEN p.status = 'dibayar' THEN 1 ELSE 0 END) AS transaksi,
                            COALESCE(SUM(CASE WHEN p.status = 'dibayar' THEN p.total ELSE 0 END), 0) AS omset
                        "
                    );

                    $omset = (float) $agregat->omset;
                    $lunas = (int) $agregat->lunas;

                    return [
                        'transaksi' => $lunas,
                        'omset' => $omset,
                        'rata' => $lunas > 0 ? $omset / $lunas : 0,
                        'batal' => (int) $agregat->jumlah_batal,
                        'nilai_batal' => (float) $agregat->nilai_batal,
                        'hari_ini' => (int) $hariIni->transaksi,
                        'omset_hari_ini' => (float) $hariIni->omset,
                    ];
                },
                keyColumn: 'p.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'no_struk' => '<a class="pos-cell-code" href="'.route('web.penjualan.show', $r->id).'">'.e($r->no_struk).'</a>',
                    'waktu' => '<span class="pos-cell-title nowrap">'.e(Angka::tanggal($r->waktu)).'</span>'
                        .'<div class="pos-cell-sub">'.e(Angka::jam($r->waktu)).'</div>',
                    'outlet' => e($r->outlet_nama ?: '-'),
                    'jenis' => '<span class="pos-badge pos-badge-neutral">'.e(Angka::jenisPesanan($r->jenis_pesanan)).'</span>',
                    'pelanggan' => '<span class="pos-cell-title">'.e($r->nama_pelanggan ?: 'Umum').'</span>',
                    'metode' => e($metode[$r->metode_bayar_id] ?? '-'),
                    'total' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->total)).'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.Angka::nadaPesanan($r->status).'">'
                        .'<i class="pos-badge-dot" aria-hidden="true"></i>'.e(Angka::statusPesanan($r->status)).'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .($r->status === 'draft' && auth()->user()?->bolehLihat('web.penjualan.edit')
                            ? '<a class="pos-btn pos-btn-primary pos-btn-sm" href="'.route('web.penjualan.edit', $r->id).'">'
                            .'<i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</a>'
                            .'<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.penjualan.show', $r->id).'?lunasi=1">'
                            .'<i class="fa-solid fa-circle-check" aria-hidden="true"></i> Lunasi</a>' : '')
                        .'<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.penjualan.show', $r->id).'">'
                        .'<i class="fa-solid fa-receipt" aria-hidden="true"></i> Struk</a></div>',
                ])->all(),
            );
        });
    }

    public function show($id)
    {
        $pesanan = Pesanan::with(['outlet', 'metodeBayar', 'kasir', 'member', 'items.opsi', 'items.tanpa'])->findOrFail($id);

        if (! auth()->user()->canAccessOutlet($pesanan->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses ke data pesanan outlet lain.');
        }

        $strukHeader = DB::table('v_struk')->where('pesanan_id', $id)->first();
        $strukItems = DB::table('v_struk_item')->where('pesanan_id', $id)->get();

        // Jejak audit pesanan ini: diskon yang diberikan, pembatalan, dan
        // siapa yang melakukannya. Tanpa ini, "kenapa struk ini Rp 0" tidak
        // punya jawaban di halaman struk itu sendiri.
        $jejak = LogAktivitasController::untukReferensi('pesanan', $pesanan->id);

        // Daftar metode untuk modal Lunasi (hanya relevan saat pesanan masih draf).
        $metodeAktif = $pesanan->status === 'draft'
            ? MetodeBayar::where('aktif', true)->orderBy('id')->get()
            : collect();

        return view('penjualan.show', compact('pesanan', 'strukHeader', 'strukItems', 'jejak', 'metodeAktif'));
    }

    /**
     * Tiket dapur — cetakan besar untuk juru masak.
     * Tanpa harga, hanya apa yang harus dibuat + catatan/varian/tanpa.
     */
    public function tiket($id)
    {
        $pesanan = Pesanan::with(['outlet', 'kasir', 'items.opsi', 'items.tanpa.bahan'])
            ->findOrFail($id);

        if (! auth()->user()->canAccessOutlet($pesanan->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses ke tiket pesanan outlet lain.');
        }

        return view('penjualan.tiket', compact('pesanan'));
    }

    /**
     * Edit draf pesanan — hanya status draft yang bisa diubah.
     * Draf tidak menyentuh stok/uang, jadi aman ditulis ulang.
     */
    public function edit($id)
    {
        $pesanan = Pesanan::with(['items.opsi', 'items.tanpa'])->findOrFail($id);

        if ($pesanan->status !== 'draft') {
            return redirect()->route('web.penjualan.show', $id)
                ->with('error', 'Hanya pesanan draf yang bisa diubah.');
        }

        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $kategoriList = KategoriProduk::orderBy('urutan')->get();
        $produkList = Produk::with(['kategori'])
            ->where('aktif', true)->orderBy('urutan')->get();
        $stokProduk = DB::table('v_stok_produk')
            ->where('outlet_id', $pesanan->outlet_id)->get()->keyBy('produk_id');
        $metodeBayarList = MetodeBayar::where('aktif', true)->orderBy('id')->get();
        $diskon = Diskon::ringkas();
        // Disusun di PHP: @json() Blade gagal bila ekspresinya memuat array
        // bersarang (lihat transfer/create), jadi bentuk akhir cart dirakit di sini.
        $cartAwal = $pesanan->items->map(fn ($it) => [
            'produk_id' => $it->produk_id,
            'nama' => $it->nama_produk,
            'harga_jual' => (float) $it->harga_satuan,
            'harga_online' => (float) ($stokProduk->get($it->produk_id)?->harga_online ?: $it->harga_satuan),
            'jumlah' => (float) $it->jumlah,
            'catatan' => $it->catatan,
            'opsi_ids' => $it->opsi->pluck('opsi_id')->values()->all(),
            'tanpa_bahan_ids' => $it->tanpa->pluck('bahan_id')->values()->all(),
        ])->values()->all();

        return view('penjualan.edit', compact(
            'pesanan',
            'outlets',
            'kategoriList',
            'produkList',
            'stokProduk',
            'metodeBayarList',
            'diskon',
            'cartAwal'
        ) + [
            'diskonMaks' => Angka::angka($diskon['maks']),
            'diskonAmbang' => Angka::angka($diskon['ambang']),
        ]);
    }

    /**
     * Parse nominal yang diketik orang sebelum divalidasi.
     *
     * Tanpa ini "50.000" lolos aturan `numeric` sebagai 50. Di POS itu berarti
     * kembalian dihitung dari lima puluh rupiah, dan diskon Rp 1.000 menjadi
     * Rp 1 — semuanya tanpa pesan apa pun. Sisi klien (resources/js/modules/
     * format.js parseNominal) memakai aturan yang sama; kedua sisi harus seiring.
     */
    private function bersihkanNominal(Request $request): void
    {
        foreach (['uang_diterima', 'diskon', 'potongan_platform'] as $kolom) {
            if ($request->has($kolom)) {
                $request->merge([$kolom => $this->cleanNumber($request->input($kolom))]);
            }
        }
    }

    /**
     * Simpan ulang draf: tulis ulang item, hitung ulang total via SP.
     */
    public function update(Request $request, $id)
    {
        $pesanan = Pesanan::findOrFail($id);

        if ($pesanan->status !== 'draft') {
            return $this->posGagal($request, 'Hanya pesanan draf yang bisa diubah.');
        }

        $this->bersihkanNominal($request);

        $validated = $request->validate([
            'jenis_pesanan' => 'required|in:makan_di_tempat,bungkus,online',
            'platform_online' => 'nullable|string|max:30',
            'potongan_platform' => 'nullable|numeric|min:0|max:100000000',
            'member_id' => 'nullable|integer|exists:member,id',
            'promo_kode' => 'nullable|string|max:30',
            'nama_pelanggan' => 'nullable|string|max:100',
            'no_telepon_pelanggan' => 'nullable|string|max:20',
            'catatan' => 'nullable|string|max:255',
            'diskon' => 'nullable|numeric|min:0',
            'diskon_alasan' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:100',
            'items.*.produk_id' => 'required|exists:produk,id_produk',
            'items.*.jumlah' => 'required|numeric|min:1|max:1000',
            'items.*.opsi_ids' => 'nullable|array|max:20',
            'items.*.opsi_ids.*' => 'integer|exists:opsi_produk,id',
            'items.*.tanpa_bahan_ids' => 'nullable|array|max:20',
            'items.*.tanpa_bahan_ids.*' => 'integer|exists:bahan,id_bahan',
            'items.*.catatan' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();

        $masalahStok = $this->periksaKetersediaan((int) $pesanan->outlet_id, $validated['items'], $validated['jenis_pesanan']);
        if ($masalahStok !== null) {
            return $this->posGagal($request, $masalahStok);
        }

        try {
            $member = ! empty($validated['member_id'])
                ? Member::where('aktif', true)->find($validated['member_id'])
                : null;
            DB::transaction(function () use ($pesanan, $validated, $member) {
                $stokProduk = DB::table('v_stok_produk')
                    ->where('outlet_id', $pesanan->outlet_id)->get()->keyBy('produk_id');

                // Hapus item lama beserta opsi/tanpa-nya.
                $lamaIds = PesananItem::where('pesanan_id', $pesanan->id)->pluck('id');
                if ($lamaIds->isNotEmpty()) {
                    PesananItemOpsi::whereIn('pesanan_item_id', $lamaIds)->delete();
                    PesananItemTanpa::whereIn('pesanan_item_id', $lamaIds)->delete();
                    PesananItem::where('pesanan_id', $pesanan->id)->delete();
                }

                foreach ($validated['items'] as $itemData) {
                    $produk = Produk::find($itemData['produk_id']);
                    $stokRow = $stokProduk->get($produk->id_produk);
                    $hargaSatuan = ($validated['jenis_pesanan'] === 'online' && ! empty($stokRow->harga_online))
                        ? $stokRow->harga_online
                        : ($stokRow->harga_jual ?? $produk->harga_jual);

                    $pi = PesananItem::create([
                        'pesanan_id' => $pesanan->id,
                        'produk_id' => $produk->id_produk,
                        'nama_produk' => $produk->nama,
                        'harga_satuan' => $hargaSatuan,
                        'harga_opsi' => 0,
                        'jumlah' => $itemData['jumlah'],
                        'subtotal' => 0,
                        'catatan' => $itemData['catatan'] ?? null,
                    ]);

                    if (! empty($itemData['opsi_ids'])) {
                        $opsiList = OpsiProduk::whereIn('id', $itemData['opsi_ids'])->get();
                        foreach ($opsiList as $op) {
                            PesananItemOpsi::create([
                                'pesanan_item_id' => $pi->id,
                                'opsi_id' => $op->id,
                                'nama_opsi' => $op->nama,
                                'harga_tambah' => $op->harga_tambah,
                            ]);
                        }
                    }
                    if (! empty($itemData['tanpa_bahan_ids'])) {
                        foreach ($itemData['tanpa_bahan_ids'] as $bahanId) {
                            PesananItemTanpa::create([
                                'pesanan_item_id' => $pi->id,
                                'bahan_id' => $bahanId,
                            ]);
                        }
                    }
                }

                $pesanan->update([
                    'jenis_pesanan' => $validated['jenis_pesanan'],
                    'platform_online' => $validated['jenis_pesanan'] === 'online' ? ($validated['platform_online'] ?? null) : null,
                    'potongan_platform' => $validated['jenis_pesanan'] === 'online' ? (float) ($validated['potongan_platform'] ?? 0) : 0,
                    'nama_pelanggan' => $member?->nama ?? (($validated['nama_pelanggan'] ?? null) ?: 'Pelanggan Walk-in'),
                    'no_telepon_pelanggan' => $member?->no_telepon ?? ($validated['no_telepon_pelanggan'] ?? null),
                    'member_id' => $member?->id,
                    'promo_kode' => ! empty($validated['promo_kode']) ? strtoupper(trim($validated['promo_kode'])) : null,
                    'catatan' => $validated['catatan'] ?? null,
                    'diskon' => 0,
                ]);
            });

            DB::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            $pesanan->refresh();

            $diskonPromo = $this->diskonPromo($pesanan, $validated['promo_kode'] ?? null);
            if (is_string($diskonPromo)) {
                return $this->posGagal($request, $diskonPromo);
            }
            $diskonManual = Diskon::proses(
                (float) ($validated['diskon'] ?? 0),
                (float) $pesanan->subtotal,
                $validated['diskon_alasan'] ?? null,
                $user,
            );
            $diskon = Diskon::gabungPromo(
                $diskonManual,
                (float) $diskonPromo['nominal'],
                $diskonPromo['kode'],
                (float) $pesanan->subtotal,
            );
            $pesanan->update($diskon);
            DB::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            $pesanan->refresh();

            JejakAudit::catat(
                'pesanan.ubah-draf',
                'pesanan',
                $pesanan->id,
                "Draf {$pesanan->no_struk} diubah: ".count($validated['items']).' item',
                [],
                ['total' => $pesanan->total],
                ['total']
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'sukses' => true,
                    'pesanan_id' => $pesanan->id,
                    'total' => (float) $pesanan->total,
                    'redirect' => route('web.penjualan.show', $pesanan->id),
                ]);
            }

            return redirect()->route('web.penjualan.show', $pesanan->id)
                ->with('sukses', "Draf {$pesanan->no_struk} berhasil diperbarui.");
        } catch (ValidationException $e) {
            return $this->posGagal($request, (string) collect($e->errors())->flatten()->first());
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e))->withInput();
        }
    }

    /**
     * Lunasi pesanan draf manual — pelindung untuk draf hasil sync offline
     * yang pembayarannya gagal/terlewat. Memakai SP yang sama dengan POS
     * (sp_bayar_pesanan) sehingga stok, HPP, dan nomor struk tetap konsisten.
     */
    public function lunasi(Request $request, $id)
    {
        $user = auth()->user();
        if (! $user->bolehLihat('web.penjualan.edit')) {
            abort(403);
        }

        $pesanan = Pesanan::findOrFail($id);
        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return back()->with('error', 'Anda tidak punya akses ke pesanan outlet ini.');
        }
        if ($pesanan->status !== 'draft') {
            return back()->with('error', 'Hanya pesanan berstatus draf yang bisa dilunasi.');
        }

        if ($request->has('uang_diterima')) {
            $request->merge(['uang_diterima' => $this->cleanNumber($request->input('uang_diterima'))]);
        }

        $validated = $request->validate([
            'metode_bayar_id' => 'required|integer|exists:metode_bayar,id',
            'uang_diterima' => 'nullable|numeric|min:0',
        ]);

        if (! MetodeBayar::where('id', $validated['metode_bayar_id'])->where('aktif', true)->exists()) {
            return back()->with('error', 'Metode bayar tidak aktif.');
        }

        try {
            DB::statement('CALL sp_bayar_pesanan(?, ?, ?, ?)', [
                $pesanan->id,
                $validated['metode_bayar_id'],
                $validated['uang_diterima'] ?? $pesanan->total,
                $user->id,
            ]);

            $pesanan->refresh();
            $this->tambahPoinMember($pesanan);

            JejakAudit::catat(
                'pesanan.lunasi',
                'pesanan',
                $pesanan->id,
                "Pelunasan draf pesanan {$pesanan->no_struk} ({$this->namaMetode($validated['metode_bayar_id'])})",
                [],
                ['status' => 'dibayar', 'total' => $pesanan->total],
                ['status']
            );

            return redirect()->route('web.penjualan.show', $id)
                ->with('sukses', 'Pesanan dilunasi. Stok bahan sudah dipotong.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    /** Nama metode untuk jejak audit. */
    private function namaMetode(int $id): string
    {
        return MetodeBayar::where('id', $id)->value('nama') ?? '-';
    }

    public function batalkan(Request $request, $id)
    {
        $validated = $request->validate([
            'alasan' => 'required|string|max:255',
            'kembalikan_stok' => 'required|boolean',
        ]);

        $user = auth()->user();

        try {
            DB::statement('CALL sp_batalkan_pesanan(?, ?, ?, ?)', [
                $id,
                $validated['alasan'],
                $user->id,
                $validated['kembalikan_stok'] ? 1 : 0,
            ]);

            // Pembatalan mengembalikan uang dan menyentuh stok, jadi harus bisa
            // ditelusuri: siapa, kenapa, dan apakah stok dikembalikan.
            $pesanan = Pesanan::find($id);

            JejakAudit::catat(
                'pesanan.batal',
                'pesanan',
                $id,
                "Pembatalan pesanan {$pesanan?->no_struk}: {$validated['alasan']}",
                [],
                [
                    'status' => 'batal',
                    'total' => $pesanan?->total,
                    'kembalikan_stok' => (bool) $validated['kembalikan_stok'],
                ],
                ['status', 'total', 'kembalikan_stok']
            );

            return redirect()->route('web.penjualan.show', $id)
                ->with('sukses', 'Pesanan berhasil dibatalkan.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }
}
