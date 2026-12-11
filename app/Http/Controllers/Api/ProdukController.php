<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriProduk;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProdukController extends Controller
{
    /** Berapa banyak produk yang dikirim ke chip "Terlaris" (PRD 11.2). */
    private const TERLARIS_MAKS = 6;

    /**
     * GET /api/v1/produk
     * Sesuai PRD Bagian 15.2
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $outletId = $user->outlet_id ?? $request->query('outlet_id');

        if (!$outletId) {
            return response()->json([
                'pesan' => 'Parameter outlet_id diperlukan',
            ], 422);
        }

        // 1. Ambil daftar kategori aktif
        $kategori = KategoriProduk::where('aktif', true)
            ->orderBy('urutan')
            ->get(['id', 'nama', 'urutan']);

        // 2. Ambil data stok produk dari view v_stok_produk untuk outlet ini
        $stokProduk = DB::table('v_stok_produk')
            ->where('outlet_id', $outletId)
            ->get()
            ->keyBy('produk_id');

        // 3. Ambil data bahan penghambat dari view v_bahan_penghambat
        $bahanPenghambat = DB::table('v_bahan_penghambat')
            ->where('outlet_id', $outletId)
            ->get()
            ->keyBy('produk_id');

        // 4. Ambil master produk aktif dengan grup opsi dan bahan opsional
        $produkList = Produk::with([
            'grupOpsi' => function ($q) {
                $q->where('aktif', true)->orderBy('urutan');
            },
            'grupOpsi.opsi' => function ($q) {
                $q->where('aktif', true)->orderBy('urutan');
            },
            'resep' => function ($q) {
                $q->where('wajib', false)->with('bahan');
            },
        ])
        ->where('aktif', true)
        ->orderBy('urutan')
        ->get();

        $resultProduk = [];

        foreach ($produkList as $p) {
            $stokInfo = $stokProduk->get($p->id_produk);
            $penghambatInfo = $bahanPenghambat->get($p->id_produk);

            $sisaPorsi = $stokInfo ? (int) $stokInfo->sisa_porsi : 0;
            $bisaDijual = $stokInfo ? (bool) $stokInfo->bisa_dijual : false;
            $habisManual = $stokInfo ? (bool) $stokInfo->habis_manual : false;

            $statusStok = 'tersedia';
            if ($habisManual || !$bisaDijual || $sisaPorsi <= 0) {
                $statusStok = 'habis';
            } elseif ($sisaPorsi <= 5) {
                $statusStok = 'menipis';
            }

            // Grup opsi
            $grupOpsiFormatted = $p->grupOpsi->map(function ($g) {
                return [
                    'id' => $g->id,
                    'nama' => $g->nama,
                    'tipe' => $g->tipe,
                    'wajib' => (bool) $g->wajib_pilih,
                    'opsi' => $g->opsi->map(function ($o) {
                        return [
                            'id' => $o->id,
                            'nama' => $o->nama,
                            'harga_tambah' => (float) $o->harga_tambah,
                        ];
                    }),
                ];
            });

            // Bahan opsional (bisa dipilih "tanpa" oleh pelanggan)
            $bahanOpsional = $p->resep->map(function ($r) {
                return [
                    'bahan_id' => $r->bahan_id,
                    'nama' => $r->bahan?->nama_bahan,
                ];
            })->values();

            $resultProduk[] = [
                'id' => $p->id_produk,
                'kode' => $p->kode,
                'nama' => $p->nama,
                'kategori_id' => $p->kategori_id,
                'jenis' => $p->jenis,
                'harga' => (float) ($stokInfo->harga_jual ?? $p->harga_jual),
                'harga_online' => (float) ($stokInfo->harga_online ?? $p->harga_online ?? $p->harga_jual),
                'stok' => $sisaPorsi,
                // Batas per jenis pesanan. v_stok_produk memakai NULL untuk
                // "tanpa batas", jadi null diteruskan apa adanya — aplikasi
                // cukup memperlakukannya sebagai tak terbatas. Tanpa dua nilai
                // ini, kasir bisa memilih jumlah yang ditolak server saat bayar
                // karena stoknya hanya cukup untuk jenis pesanan lain.
                'sisa_makan_di_tempat' => $stokInfo ? ($stokInfo->sisa_makan_di_tempat !== null ? (int) $stokInfo->sisa_makan_di_tempat : null) : null,
                'sisa_bungkus' => $stokInfo ? ($stokInfo->sisa_bungkus !== null ? (int) $stokInfo->sisa_bungkus : null) : null,
                'status_stok' => $statusStok,
                'penghambat' => $penghambatInfo ? [
                    'bahan_id' => $penghambatInfo->bahan_id,
                    'nama_bahan' => $penghambatInfo->nama_bahan,
                    'sisa_porsi' => (int) $penghambatInfo->sisa_porsi,
                ] : null,
                'grup_opsi' => $grupOpsiFormatted,
                'bahan_opsional' => $bahanOpsional,
            ];
        }

        // 5. Produk terlaris bulan ini untuk chip "Terlaris" (PRD 11.2).
        // v_produk_terlaris sudah dikelompokkan per bulan, jadi cukup ambil
        // bulan berjalan dan ambil 6 teratas saja.
        $bulanIni = now()->format('Y-m');
        $terlaris = DB::table('v_produk_terlaris')
            ->where('outlet_id', $outletId)
            ->where('bulan', $bulanIni)
            ->orderByDesc('jumlah_terjual')
            ->limit(self::TERLARIS_MAKS)
            ->pluck('produk_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return response()->json([
            'diperbarui' => now()->toIso8601String(),
            'kategori' => $kategori,
            'produk' => $resultProduk,
            'terlaris' => $terlaris,
        ], 200);
    }
}
