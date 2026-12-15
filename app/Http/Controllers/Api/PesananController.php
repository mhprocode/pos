<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KasShift;
use App\Models\Member;
use App\Models\OpsiProduk;
use App\Models\Pesanan;
use App\Models\PesananItem;
use App\Models\PesananItemOpsi;
use App\Models\PesananItemTanpa;
use App\Models\Produk;
use App\Models\Promo;
use App\Models\Shift;
use App\Services\DatabaseProcedureService;
use App\Support\Diskon;
use App\Support\GerbangPos;
use App\Support\JejakAudit;
use App\Support\TanggalBisnis;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PesananController extends Controller
{
    /**
     * GET /api/v1/pesanan
     * Riwayat pesanan hari ini untuk outlet (PRD 9.2, 11.5)
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $outletId = $user->outlet_id ?? $request->query('outlet_id');

        if (! $outletId) {
            return response()->json(['pesan' => 'Parameter outlet_id diperlukan'], 422);
        }

        // Tanggal bisnis = waktu - 4 jam
        $tanggalBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');

        $query = Pesanan::with(['items.opsi', 'items.tanpa.bahan', 'metodeBayar', 'kasir'])
            ->where('outlet_id', $outletId)
            ->where('tanggal', $tanggalBisnis)
            ->orderByDesc('id');

        if (in_array($request->query('status'), ['draft', 'dibayar', 'batal'], true)) {
            $query->where('status', $request->query('status'));
        }

        $pesananList = $query->get()->map(function ($p) {
            // Android riwayat menampilkan baris "kasir yang memproses";
            // tanpa ini yang terbaca cuma nama pelanggan ("Walk-in").
            $p->kasir_nama = $p->kasir?->nama;

            return $p;
        });

        return response()->json([
            'tanggal_bisnis' => $tanggalBisnis,
            'pesanan' => $pesananList,
        ], 200);
    }

    /**
     * Parse nominal yang diketik orang sebelum divalidasi.
     *
     * Tanpa ini "50.000" lolos aturan `numeric` sebagai 50: kembalian dihitung
     * dari lima puluh rupiah dan diskon seribu rupiah menjadi satu rupiah,
     * tanpa pesan apa pun. Aturannya sama dengan cleanNumber() dan dengan
     * parseNominal() di resources/js/modules/format.js.
     *
     * Menangani bentuk datar (POS web, pembayaran) dan bentuk bersarang
     * (`pesanan.*`, antrean offline Android yang dikirim sekaligus banyak).
     */
    private function bersihkanNominal(Request $request): void
    {
        $kolom = ['uang_diterima', 'diskon', 'potongan_platform'];

        foreach ($kolom as $k) {
            if ($request->has($k)) {
                $request->merge([$k => $this->cleanNumber($request->input($k))]);
            }
        }

        $antrean = $request->input('pesanan');

        if (! is_array($antrean)) {
            return;
        }

        foreach ($antrean as $i => $pesanan) {
            if (! is_array($pesanan)) {
                continue;
            }

            foreach ($kolom as $k) {
                if (array_key_exists($k, $pesanan)) {
                    $antrean[$i][$k] = $this->cleanNumber($pesanan[$k]);
                }
            }
        }

        $request->merge(['pesanan' => $antrean]);
    }

    /**
     * POST /api/v1/pesanan
     * Buat pesanan draft (PRD 15.3)
     */
    public function store(Request $request): JsonResponse
    {
        $this->bersihkanNominal($request);

        $validated = $request->validate([
            'kunci_unik' => 'nullable|string|max:36',
            'outlet_id' => 'nullable|integer|exists:outlet,id',
            'jenis_pesanan' => 'required|in:makan_di_tempat,bungkus,online',
            'platform_online' => 'nullable|string|max:30',
            'potongan_platform' => 'nullable|numeric|min:0|max:100000000',
            'member_id' => 'nullable|integer|exists:member,id',
            'promo_kode' => 'nullable|string|max:30',
            'nama_pelanggan' => 'nullable|string|max:100',
            'no_telepon_pelanggan' => 'nullable|string|max:20',
            'shift_id' => 'nullable|integer|exists:shift,id',
            'catatan' => 'nullable|string|max:255',
            // Diskon tidak lagi bebas di API: plafon, ambang alasan, dan
            // persetujuan owner dicek di App\Support\Diskon.
            'diskon' => 'nullable|numeric|min:0',
            'diskon_alasan' => 'nullable|string|max:255',
            'item' => 'required|array|min:1',
            'item.*.produk_id' => 'required|integer|exists:produk,id_produk',
            'item.*.jumlah' => 'required|numeric|min:1',
            'item.*.opsi_ids' => 'nullable|array',
            'item.*.opsi_ids.*' => 'integer|exists:opsi_produk,id',
            'item.*.tanpa_bahan_ids' => 'nullable|array',
            'item.*.tanpa_bahan_ids.*' => 'integer|exists:bahan,id_bahan',
            'item.*.catatan' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $diminta = $validated['outlet_id'] ?? null;

        // Outlet_id yang dikirim dan outlet milik akun TIDAK boleh sama sekali
        // diabaikan. Sebelumnya outlet_id milik kasir selalu menang diam-diam:
        // kasir yang mengirim outlet_id=2 tetap mendapat HTTP 201, padahal
        // pesanannya tersimpan di outlet 1. Tidak ada galat, jadi kasir
        // mengira ia menjual di outlet 2 sementara rekap kas outlet 2 tidak
        // pernah bertambah. Sekarang permintaannya ditolak.
        if ($diminta !== null && $user->outlet_id !== null && (int) $diminta !== (int) $user->outlet_id) {
            return response()->json([
                'pesan' => 'Pesanan ini hanya bisa dicatat di outlet Anda sendiri.',
            ], 403);
        }

        $outletId = $user->outlet_id ?? $diminta;

        if (! $outletId) {
            return response()->json(['pesan' => 'Outlet kasir tidak valid'], 422);
        }

        // Akun tanpa outlet (owner) tetap terikat aturan akses.
        if (! $user->canAccessOutlet((int) $outletId)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        $gerbangPos = GerbangPos::periksa($user, (int) $outletId);
        if (! $gerbangPos['lolos']) {
            return response()->json([
                'pesan' => $gerbangPos['pesan'],
                'kode' => 'gerbang_pos_belum_lengkap',
                'gerbang_pos' => $gerbangPos,
            ], 422);
        }

        // 1. Idempotensi: cek apakah kunci_unik sudah pernah diproses
        if (! empty($validated['kunci_unik'])) {
            $existing = Pesanan::where('kunci_unik', $validated['kunci_unik'])->first();
            if ($existing) {
                return response()->json($this->ringkasan($existing), 200);
            }
        }

        try {
            $pesanan = $this->buatDraf($validated, $user, (int) $outletId);

            return response()->json(array_merge($this->ringkasan($pesanan), [
                'platform_online' => $pesanan->platform_online,
            ]), 201);
        } catch (QueryException $e) {
            DB::rollBack();

            // Balapan kunci unik: permintaan yang sama dikirim dua kali hampir
            // bersamaan (jaringan HP putus lalu aplikasi mengulang). Yang kalah
            // tidak perlu error — pesanannya memang sudah dibuat.
            if (! empty($validated['kunci_unik']) && $this->kunciTertabrak($e)) {
                $existing = Pesanan::where('kunci_unik', $validated['kunci_unik'])->first();
                if ($existing) {
                    return response()->json($this->ringkasan($existing), 200);
                }
            }

            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private function ringkasan(Pesanan $pesanan): array
    {
        $pesanan->refresh();

        return [
            'pesanan_id' => $pesanan->id,
            'no_struk' => $pesanan->no_struk,
            'status' => $pesanan->status,
            'subtotal' => (float) $pesanan->subtotal,
            'diskon' => (float) $pesanan->diskon,
            'pajak' => (float) $pesanan->pajak,
            'total' => (float) $pesanan->total,
            'potongan_platform' => (float) $pesanan->potongan_platform,
            'platform_online' => $pesanan->platform_online,
        ];
    }

    /** Apakah exception ini pelanggaran indeks unik kunci_unik? */
    private function kunciTertabrak(QueryException $e): bool
    {
        return str_contains((string) ($e->errorInfo[2] ?? $e->getMessage()), 'pesanan_kunci_unik_unique');
    }

    /** @return array{nominal:float,kode:?string} */
    private function diskonPromoApi(Pesanan $pesanan, ?string $kode): array
    {
        $kode = strtoupper(trim((string) ($kode ?? '')));
        if ($kode === '') {
            return ['nominal' => 0, 'kode' => null];
        }
        $promo = Promo::where('kode', $kode)->first();
        if (! $promo || ! $promo->berlakuPada($pesanan->tanggal?->toDateString() ?? TanggalBisnis::tanggal())) {
            throw ValidationException::withMessages(['promo_kode' => "Kode promo {$kode} tidak valid."]);
        }
        $nominal = $promo->hitungDiskon((float) $pesanan->subtotal);
        if ($nominal <= 0) {
            throw ValidationException::withMessages(['promo_kode' => "Promo {$kode} butuh belanja minimal Rp ".number_format($promo->min_belanja, 0, ',', '.').'.']);
        }

        return ['nominal' => $nominal, 'kode' => $kode];
    }

    /**
     * POST /api/v1/pesanan/bulk — antrean offline.
     * Android menyimpan transaksi saat internet mati (dengan kunci_unik per
     * struk), lalu mengirim sekaligus saat online. Idempoten per kunci.
     */
    public function bulk(Request $request): JsonResponse
    {
        $this->bersihkanNominal($request);

        $validated = $request->validate([
            'pesanan' => 'required|array|min:1|max:50',
            'pesanan.*.kunci_unik' => 'required|string|max:36',
            'pesanan.*.outlet_id' => 'nullable|integer|exists:outlet,id',
            'pesanan.*.jenis_pesanan' => 'required|in:makan_di_tempat,bungkus,online',
            'pesanan.*.platform_online' => 'nullable|string|max:30',
            'pesanan.*.potongan_platform' => 'nullable|numeric|min:0|max:100000000',
            'pesanan.*.member_id' => 'nullable|integer|exists:member,id',
            'pesanan.*.promo_kode' => 'nullable|string|max:30',
            'pesanan.*.nama_pelanggan' => 'nullable|string|max:100',
            'pesanan.*.no_telepon_pelanggan' => 'nullable|string|max:20',
            'pesanan.*.shift_id' => 'nullable|integer|exists:shift,id',
            'pesanan.*.catatan' => 'nullable|string|max:255',
            'pesanan.*.diskon' => 'nullable|numeric|min:0',
            'pesanan.*.diskon_alasan' => 'nullable|string|max:255',
            'pesanan.*.item' => 'required|array|min:1',
            'pesanan.*.item.*.produk_id' => 'required|integer|exists:produk,id_produk',
            'pesanan.*.item.*.jumlah' => 'required|numeric|min:1',
            'pesanan.*.item.*.opsi_ids' => 'nullable|array',
            'pesanan.*.item.*.opsi_ids.*' => 'integer|exists:opsi_produk,id',
            'pesanan.*.item.*.tanpa_bahan_ids' => 'nullable|array',
            'pesanan.*.item.*.tanpa_bahan_ids.*' => 'integer|exists:bahan,id_bahan',
            'pesanan.*.item.*.catatan' => 'nullable|string|max:255',
            // Antrean offline Android kini ikut membawa metode & nominal yang
            // dipilih kasir saat jaringan mati, supaya sync otomatis LUNAS
            // (bukan menumpuk jadi draf yang harus dibayar manual).
            'pesanan.*.metode_bayar_id' => 'nullable|integer|exists:metode_bayar,id',
            'pesanan.*.uang_diterima' => 'nullable|numeric|min:0',
        ]);

        $user = $request->user();
        $hasil = [];

        foreach ($validated['pesanan'] as $order) {
            $diminta = $order['outlet_id'] ?? null;

            // Sama seperti store(): outlet yang dikirim tidak boleh diam-diam
            // diganti. Antrean offline biasanya sudah membawa outlet_id, jadi
            // tanpa cek ini kasir antrekan yang salah outlet akan terlihat
            // "sukses" padahal tersimpan di outlet lain.
            if ($diminta !== null && $user->outlet_id !== null && (int) $diminta !== (int) $user->outlet_id) {
                $hasil[] = ['kunci_unik' => $order['kunci_unik'], 'sukses' => false,
                    'pesan' => 'Pesanan hanya bisa dicatat di outlet Anda sendiri.'];

                continue;
            }

            $outletId = $user->outlet_id ?? $diminta;
            if (! $outletId || ! $user->canAccessOutlet((int) $outletId)) {
                $hasil[] = ['kunci_unik' => $order['kunci_unik'], 'sukses' => false, 'pesan' => 'Akses outlet ditolak.'];

                continue;
            }
            if ($existing = Pesanan::where('kunci_unik', $order['kunci_unik'])->first()) {
                // Retry setelah timeout: kalau draf tertinggal belum lunas
                // (kirim putus setelah buatDraf, sebelum bayar), selesaikan
                // pembayarannya sekarang — bukan berhenti sebagai draf.
                if ($existing->status === 'draft' && ! empty($order['metode_bayar_id'])) {
                    $this->bayarPesananAntrean($existing, $order, $user, $hasil, $order['kunci_unik'], duplikat: true);

                    continue;
                }
                $hasil[] = array_merge(['kunci_unik' => $order['kunci_unik'], 'sukses' => true, 'duplikat' => true], $this->ringkasan($existing));

                continue;
            }
            try {
                $pesanan = $this->buatDraf($order, $user, (int) $outletId);
                if (! empty($order['metode_bayar_id'])) {
                    $this->bayarPesananAntrean($pesanan, $order, $user, $hasil, $order['kunci_unik']);
                } else {
                    $hasil[] = array_merge(['kunci_unik' => $order['kunci_unik'], 'sukses' => true], $this->ringkasan($pesanan));
                }
            } catch (ValidationException $e) {
                $hasil[] = ['kunci_unik' => $order['kunci_unik'], 'sukses' => false,
                    'pesan' => (string) collect($e->errors())->flatten()->first()];
            } catch (\Throwable $e) {
                $kunci = $order['kunci_unik'] ?? null;
                if ($kunci && ($found = Pesanan::where('kunci_unik', $kunci)->first())) {
                    $hasil[] = array_merge(['kunci_unik' => $kunci, 'sukses' => true, 'duplikat' => true], $this->ringkasan($found));
                } else {
                    $hasil[] = ['kunci_unik' => $order['kunci_unik'], 'sukses' => false, 'pesan' => 'Gagal menyimpan draf.'];
                }
            }
        }

        return response()->json(['hasil' => $hasil, 'total' => count($hasil),
            'berhasil' => collect($hasil)->where('sukses', true)->count()], 200);
    }

    /**
     * Bayar pesanan hasil antrean offline via sp_bayar_pesanan.
     *
     * Kegagalan pembayaran (mis. stok tiba-tiba kurang) TIDAK membatalkan
     * pesanan: ia tetap tersimpan sebagai draf dan item hasil diberi pesan,
     * supaya kasir tetap melihat orderannya dan bisa melunasinya manual —
     * data penjualan tidak pernah hilang demi satu langkah bayar.
     */
    private function bayarPesananAntrean(Pesanan $pesanan, array $order, $user, array &$hasil, string $kunci, bool $duplikat = false): void
    {
        $penanda = $duplikat ? ['duplikat' => true] : [];
        try {
            DatabaseProcedureService::statement('CALL sp_bayar_pesanan(?, ?, ?, ?)', [
                $pesanan->id,
                (int) $order['metode_bayar_id'],
                (float) ($order['uang_diterima'] ?? $pesanan->total),
                $user->id,
            ]);

            $pesanan->refresh();
            if ($pesanan->member_id) {
                $poin = (int) floor(((float) $pesanan->total) / 10000);
                if ($poin > 0) {
                    Member::where('id', $pesanan->member_id)->increment('poin', $poin);
                }
            }
            $hasil[] = array_merge(['kunci_unik' => $kunci, 'sukses' => true, 'lunas' => true], $penanda, $this->ringkasan($pesanan));
        } catch (\Throwable $e) {
            $pesan = $e instanceof ValidationException
                ? (string) collect($e->errors())->flatten()->first()
                : app(DatabaseProcedureService::class)->mapErrorMessage($e);
            $hasil[] = array_merge(
                ['kunci_unik' => $kunci, 'sukses' => true, 'lunas' => false,
                    'pesan' => 'Tersimpan sebagai draf: '.$pesan],
                $penanda,
                $this->ringkasan($pesanan)
            );
        }
    }

    /** Buat satu draf dari data yang sudah divalidasi (dipakai store & bulk). */
    private function buatDraf(array $data, $user, int $outletId): Pesanan
    {
        $shiftId = $data['shift_id'] ?? null;
        if (! $shiftId) {
            $shiftId = KasShift::where('outlet_id', $outletId)
                ->where('tanggal', TanggalBisnis::tanggal())
                ->whereNull('kas_fisik')
                ->latest('id')
                ->value('shift_id')
                ?: Shift::where('outlet_id', $outletId)->where('aktif', true)->value('id');
        }

        $member = ! empty($data['member_id'])
            ? Member::where('aktif', true)->find($data['member_id'])
            : null;

        DB::beginTransaction();
        try {
            DB::statement('CALL sp_nomor_struk(?, @no_struk)', [$outletId]);
            $noStruk = DB::scalar('SELECT @no_struk');

            $pesanan = Pesanan::create([
                'outlet_id' => $outletId,
                'no_struk' => $noStruk,
                'kunci_unik' => $data['kunci_unik'] ?? null,
                'shift_id' => $shiftId,
                'kasir_id' => $user->id,
                'jenis_pesanan' => $data['jenis_pesanan'],
                'platform_online' => $data['jenis_pesanan'] === 'online' ? ($data['platform_online'] ?? null) : null,
                'potongan_platform' => $data['jenis_pesanan'] === 'online' ? (float) ($data['potongan_platform'] ?? 0) : 0,
                'nama_pelanggan' => $member?->nama ?? ($data['nama_pelanggan'] ?? null),
                'no_telepon_pelanggan' => $member?->no_telepon ?? ($data['no_telepon_pelanggan'] ?? null),
                'member_id' => $member?->id,
                'promo_kode' => ! empty($data['promo_kode']) ? strtoupper(trim($data['promo_kode'])) : null,
                'catatan' => $data['catatan'] ?? null,
                'diskon' => 0,
                'status' => 'draft',
            ]);

            $this->periksaKetersediaan($outletId, $data['item'], $data['jenis_pesanan']);

            $stokProduk = DB::table('v_stok_produk')->where('outlet_id', $outletId)->get()->keyBy('produk_id');
            foreach ($data['item'] as $itemData) {
                $produk = Produk::find($itemData['produk_id']);
                $stokRow = $stokProduk->get($produk->id_produk);
                $hargaSatuan = ($data['jenis_pesanan'] === 'online' && ! empty($stokRow->harga_online))
                    ? $stokRow->harga_online : ($stokRow->harga_jual ?? $produk->harga_jual);
                $pi = PesananItem::create([
                    'pesanan_id' => $pesanan->id, 'produk_id' => $produk->id_produk,
                    'nama_produk' => $produk->nama, 'harga_satuan' => $hargaSatuan,
                    'harga_opsi' => 0, 'jumlah' => $itemData['jumlah'],
                    'subtotal' => 0, 'catatan' => $itemData['catatan'] ?? null,
                ]);
                if (! empty($itemData['opsi_ids'])) {
                    foreach (OpsiProduk::whereIn('id', $itemData['opsi_ids'])->get() as $op) {
                        PesananItemOpsi::create(['pesanan_item_id' => $pi->id,
                            'opsi_id' => $op->id, 'nama_opsi' => $op->nama, 'harga_tambah' => $op->harga_tambah]);
                    }
                }
                if (! empty($itemData['tanpa_bahan_ids'])) {
                    foreach ($itemData['tanpa_bahan_ids'] as $bahanId) {
                        PesananItemTanpa::create(['pesanan_item_id' => $pi->id, 'bahan_id' => $bahanId]);
                    }
                }
            }

            DatabaseProcedureService::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            $pesanan->refresh();
            $diskonPromo = $this->diskonPromoApi($pesanan, $data['promo_kode'] ?? null);
            $diskonManual = Diskon::proses(
                (float) ($data['diskon'] ?? 0),
                (float) $pesanan->subtotal,
                $data['diskon_alasan'] ?? null,
                $user,
            );
            $diskon = Diskon::gabungPromo(
                $diskonManual,
                (float) $diskonPromo['nominal'],
                $diskonPromo['kode'],
                (float) $pesanan->subtotal,
            );
            $pesanan->update($diskon);
            // Panggil sp_hitung_total_pesanan sekali lagi setelah diskon diterapkan
            // agar total akhir sudah termasuk diskon (hanya 1 panggilan tambahan).
            DatabaseProcedureService::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            DB::commit();
            $pesanan->refresh();

            return $pesanan;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * PUT /api/v1/pesanan/{id} — ubah draf (PRD POS-09).
     * Hanya status draft; draf belum menyentuh stok/uang.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $pesanan = Pesanan::findOrFail($id);
        $user = $request->user();

        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke pesanan outlet ini.'], 403);
        }
        if ($pesanan->status !== 'draft') {
            return response()->json(['pesan' => 'Hanya pesanan draf yang bisa diubah.'], 422);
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
            'item' => 'required|array|min:1',
            'item.*.produk_id' => 'required|integer|exists:produk,id_produk',
            'item.*.jumlah' => 'required|numeric|min:1',
            'item.*.opsi_ids' => 'nullable|array',
            'item.*.opsi_ids.*' => 'integer|exists:opsi_produk,id',
            'item.*.tanpa_bahan_ids' => 'nullable|array',
            'item.*.tanpa_bahan_ids.*' => 'integer|exists:bahan,id_bahan',
            'item.*.catatan' => 'nullable|string|max:255',
        ]);

        $this->periksaKetersediaan((int) $pesanan->outlet_id, $validated['item'], $validated['jenis_pesanan']);

        DB::beginTransaction();
        try {
            $member = ! empty($validated['member_id'])
                ? Member::where('aktif', true)->find($validated['member_id'])
                : null;
            $stokProduk = DB::table('v_stok_produk')
                ->where('outlet_id', $pesanan->outlet_id)->get()->keyBy('produk_id');

            $lamaIds = PesananItem::where('pesanan_id', $pesanan->id)->pluck('id');
            if ($lamaIds->isNotEmpty()) {
                PesananItemOpsi::whereIn('pesanan_item_id', $lamaIds)->delete();
                PesananItemTanpa::whereIn('pesanan_item_id', $lamaIds)->delete();
                PesananItem::where('pesanan_id', $pesanan->id)->delete();
            }

            foreach ($validated['item'] as $itemData) {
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
                        PesananItemTanpa::create(['pesanan_item_id' => $pi->id, 'bahan_id' => $bahanId]);
                    }
                }
            }

            $pesanan->update([
                'jenis_pesanan' => $validated['jenis_pesanan'],
                'platform_online' => $validated['jenis_pesanan'] === 'online' ? ($validated['platform_online'] ?? null) : null,
                'potongan_platform' => $validated['jenis_pesanan'] === 'online' ? (float) ($validated['potongan_platform'] ?? 0) : 0,
                'nama_pelanggan' => $member?->nama ?? ($validated['nama_pelanggan'] ?? null),
                'no_telepon_pelanggan' => $member?->no_telepon ?? ($validated['no_telepon_pelanggan'] ?? null),
                'member_id' => $member?->id,
                'promo_kode' => ! empty($validated['promo_kode']) ? strtoupper(trim($validated['promo_kode'])) : null,
                'catatan' => $validated['catatan'] ?? null,
                'diskon' => 0,
            ]);

            DatabaseProcedureService::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            $pesanan->refresh();

            $diskonPromo = $this->diskonPromoApi($pesanan, $validated['promo_kode'] ?? null);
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
            DatabaseProcedureService::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
            DB::commit();

            return response()->json($this->ringkasan($pesanan), 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Menu yang tidak dijual di outlet kasir tidak boleh masuk ke pesanan —
     * kalau lolos, resep & harga outlet akan salah dan stok terpotong keliru.
     */
    private function periksaKetersediaan(int $outletId, array $items, string $jenisPesanan): void
    {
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
            $nama = $baris->nama ?? ('Produk #'.$produkId);

            if (! $baris) {
                throw ValidationException::withMessages([
                    'item' => "Menu {$nama} tidak dijual di outlet ini.",
                ]);
            }

            if (! $baris->tersedia || $baris->habis_manual) {
                throw ValidationException::withMessages([
                    'item' => "Menu {$nama} sedang tidak tersedia di outlet ini.",
                ]);
            }

            $batas = in_array($jenisPesanan, ['bungkus', 'online'], true)
                ? $baris->sisa_bungkus
                : $baris->sisa_makan_di_tempat;

            if ($batas !== null && $jumlah > (float) $batas) {
                throw ValidationException::withMessages([
                    'item' => "Sisa porsi {$nama} hanya ".(float) $batas.' untuk jenis pesanan ini.',
                ]);
            }
        }
    }

    /**
     * DELETE /api/v1/pesanan/{id} — buang draf yang ditinggalkan kasir.
     *
     * Draf belum menyentuh stok maupun uang, jadi cukup dihapus keras supaya
     * tabel pesanan tidak menumpuk baris percuma. Pesanan yang sudah dibayar
     * atau dibatalkan tetap menolak: pembatalannya lewat sp_batalkan_pesanan
     * supaya stok dan jejaknya kembali.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $pesanan = Pesanan::findOrFail($id);
        $user = $request->user();

        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke pesanan outlet ini.'], 403);
        }
        if ($pesanan->status !== 'draft') {
            return response()->json(['pesan' => 'Hanya pesanan draf yang bisa dibuang.'], 422);
        }

        $itemIds = PesananItem::where('pesanan_id', $pesanan->id)->pluck('id');

        DB::transaction(function () use ($pesanan, $itemIds) {
            if ($itemIds->isNotEmpty()) {
                PesananItemOpsi::whereIn('pesanan_item_id', $itemIds)->delete();
                PesananItemTanpa::whereIn('pesanan_item_id', $itemIds)->delete();
                PesananItem::whereIn('id', $itemIds)->delete();
            }
            $pesanan->delete();
        });

        return response()->json(['pesan' => 'Draf pesanan dibuang.'], 200);
    }

    /**
     * POST /api/v1/pesanan/{id}/bayar
     * Bayar pesanan draft, potong stok otomatis, dan kunci HPP (PRD 15.3)
     */
    public function bayar(Request $request, int $id): JsonResponse
    {
        $this->bersihkanNominal($request);

        $validated = $request->validate([
            'metode_bayar_id' => 'required|integer|exists:metode_bayar,id',
            'uang_diterima' => 'nullable|numeric|min:0',
        ]);

        $user = $request->user();
        $pesanan = Pesanan::findOrFail($id);

        // Validasi akses outlet
        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke pesanan outlet ini.'], 403);
        }

        // Panggil SP sp_bayar_pesanan
        DatabaseProcedureService::statement('CALL sp_bayar_pesanan(?, ?, ?, ?)', [
            $pesanan->id,
            $validated['metode_bayar_id'],
            $validated['uang_diterima'] ?? 0,
            $user->id,
        ]);

        $pesanan->refresh();

        if ($pesanan->member_id) {
            $poin = (int) floor(((float) $pesanan->total) / 10000);
            if ($poin > 0) {
                Member::where('id', $pesanan->member_id)->increment('poin', $poin);
            }
        }

        return response()->json([
            'pesanan_id' => $pesanan->id,
            'no_struk' => $pesanan->no_struk,
            'status' => $pesanan->status,
            'total' => (float) $pesanan->total,
            'uang_diterima' => (float) $pesanan->uang_diterima,
            'kembalian' => (float) $pesanan->kembalian,
            'dibayar_pada' => $pesanan->dibayar_pada?->toIso8601String(),
        ], 200);
    }

    /**
     * GET /api/v1/pesanan/{id}/struk
     * Data struk lengkap untuk cetak thermal & WhatsApp (PRD 14.1, 15.3)
     */
    public function struk(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $pesanan = Pesanan::find($id);
        if (! $pesanan) {
            return response()->json(['pesan' => 'Struk pesanan tidak ditemukan.'], 404);
        }

        // Struk memuat nama pelanggan dan rincian penjualan: hanya boleh
        // dibaca oleh pengguna yang berhak atas outlet pesanan itu.
        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke struk outlet ini.'], 403);
        }

        $header = DB::table('v_struk')->where('pesanan_id', $id)->first();
        if (! $header) {
            return response()->json(['pesan' => 'Struk pesanan tidak ditemukan.'], 404);
        }

        $items = DB::table('v_struk_item')->where('pesanan_id', $id)->get();

        return response()->json([
            'struk' => $header,
            'items' => $items,
        ], 200);
    }

    /**
     * POST /api/v1/pesanan/{id}/batal
     * Membatalkan pesanan yang sudah dibayar dan mengembalikan stok.
     */
    public function batalkan(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'alasan' => 'required|string|max:255',
            'kembalikan_stok' => 'nullable|boolean',
        ]);

        $user = $request->user();

        if (! $user->isOwner() && ! $user->isAdmin()) {
            return response()->json([
                'pesan' => 'Hanya owner atau admin yang berhak membatalkan pesanan.',
            ], 403);
        }

        $pesanan = Pesanan::findOrFail($id);

        if (! $user->canAccessOutlet($pesanan->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke pesanan outlet ini.'], 403);
        }

        if ($pesanan->status !== 'dibayar') {
            return response()->json(['pesan' => 'Hanya pesanan yang sudah dibayar yang dapat dibatalkan lewat jalur ini.'], 422);
        }

        $kembalikanStok = $validated['kembalikan_stok'] ?? true;

        try {
            DatabaseProcedureService::statement('CALL sp_batalkan_pesanan(?, ?, ?, ?)', [
                $pesanan->id,
                $validated['alasan'],
                $user->id,
                $kembalikanStok ? 1 : 0,
            ]);

            $pesanan->refresh();

            JejakAudit::catat(
                'pesanan.batal_api',
                'pesanan',
                $pesanan->id,
                "Pembatalan pesanan POS Android {$pesanan->no_struk}: {$validated['alasan']}",
                [],
                [
                    'status' => 'batal',
                    'total' => $pesanan->total,
                    'kembalikan_stok' => $kembalikanStok,
                ],
                ['status', 'total', 'kembalikan_stok']
            );

            return response()->json([
                'pesan' => 'Pesanan berhasil dibatalkan dan stok dikembalikan.',
                'pesanan_id' => $pesanan->id,
                'no_struk' => $pesanan->no_struk,
                'status' => $pesanan->status,
            ], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal membatalkan pesanan via API', [
                'pesanan_id' => $pesanan->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'pesan' => 'Gagal membatalkan pesanan. Silakan coba lagi atau hubungi admin.',
            ], 500);
        }
    }
}
