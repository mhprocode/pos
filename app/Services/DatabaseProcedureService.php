<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DatabaseProcedureService
{
    /**
     * Call stored procedure with automatic retry on deadlocks and Indonesian error translation.
     */
    public static function statement(string $sql, array $bindings = [], int $maxRetries = 3)
    {
        $attempts = 0;

        while ($attempts < $maxRetries) {
            $attempts++;

            try {
                return DB::statement($sql, $bindings);
            } catch (QueryException $e) {
                $errorCode = $e->errorInfo[1] ?? null;

                // Error 1213 (Deadlock) atau 1205 (Lock wait timeout) -> retry otomatis (PRD 6 & 14.2)
                if (in_array($errorCode, [1213, 1205], true) && $attempts < $maxRetries) {
                    usleep(100000 * $attempts); // backoff 100ms, 200ms
                    continue;
                }

                $rawMessage = $e->errorInfo[2] ?? $e->getMessage();
                $translated = self::translateErrorMessage($rawMessage);

                Log::warning('Database Procedure Error: ' . $rawMessage, [
                    'sql' => $sql,
                    'bindings' => $bindings,
                    'translated' => $translated,
                ]);

                $response = response()->json([
                    'pesan' => $translated['pesan'],
                    'kode' => $translated['kode'],
                ], 422);

                throw new ValidationException(validator([], []), $response);
            }
        }
    }

    /**
     * Map exception to user-friendly string message.
     */
    public function mapErrorMessage(\Exception $e): string
    {
        $rawMessage = ($e instanceof QueryException) ? ($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
        return self::translateErrorMessage($rawMessage)['pesan'];
    }

    /**
     * Map database error messages to user-friendly Indonesian messages (PRD 14.2).
     */
    public static function translateErrorMessage(string $rawMessage): array
    {
        $mappings = [
            'Uang diterima kurang dari total pesanan' => [
                'pesan' => 'Uang yang dimasukkan kurang dari total tagihan. Masukkan uang yang cukup.',
                'kode' => 'uang_kurang',
            ],
            'Pesanan bukan berstatus draft' => [
                'pesan' => 'Pesanan ini sudah dibayar atau telah dibatalkan.',
                'kode' => 'pesanan_bukan_draft',
            ],
            'Pesanan sudah dibatalkan' => [
                'pesan' => 'Pesanan ini sudah dibatalkan sebelumnya.',
                'kode' => 'pesanan_sudah_batal',
            ],
            'Pesanan belum punya item' => [
                'pesan' => 'Keranjang masih kosong. Pilih produk terlebih dahulu.',
                'kode' => 'pesanan_kosong',
            ],
            'Metode bayar tidak valid' => [
                'pesan' => 'Metode bayar tidak valid atau tidak tersedia. Pilih metode lain.',
                'kode' => 'metode_bayar_tidak_valid',
            ],
            'Sudah ada absensi untuk shift ini hari ini' => [
                'pesan' => 'Anda sudah clock-in untuk shift ini hari ini.',
                'kode' => 'sudah_clock_in',
            ],
            'Tidak ada absensi masuk yang belum clock-out' => [
                'pesan' => 'Anda belum clock-in atau sudah clock-out sebelumnya.',
                'kode' => 'belum_clock_in',
            ],
            'Shift tidak ditemukan untuk outlet ini' => [
                'pesan' => 'Shift tidak ditemukan untuk outlet ini. Hubungi admin.',
                'kode' => 'shift_tidak_ditemukan',
            ],
            'Form stok untuk outlet, tanggal, dan shift ini sudah dibuka' => [
                'pesan' => 'Form stok shift ini sudah ada. Membuka form yang sudah dibuat.',
                'kode' => 'stok_shift_sudah_ada',
            ],
            'Stok shift sudah selesai' => [
                'pesan' => 'Form stok shift ini sudah ditutup dan tidak dapat diubah.',
                'kode' => 'stok_shift_selesai',
            ],
            'Pembelian sudah diterima' => [
                'pesan' => 'Pembelian ini sudah diterima, stok tidak ditambahkan dua kali.',
                'kode' => 'pembelian_sudah_diterima',
            ],
            'Penggajian sudah final' => [
                'pesan' => 'Penggajian periode ini sudah final dan terkunci.',
                'kode' => 'penggajian_final',
            ],
        ];

        foreach ($mappings as $key => $val) {
            if (stripos($rawMessage, $key) !== false) {
                return $val;
            }
        }

        // Check if message extracted from SIGNAL
        if (preg_match('/(?:1644|45000)\s*:\s*(.+)$/i', $rawMessage, $matches)) {
            return [
                'pesan' => trim($matches[1]),
                'kode' => 'aturan_bisnis',
            ];
        }

        return [
            'pesan' => 'Terjadi kesalahan sistem, silakan coba lagi atau hubungi admin.',
            'kode' => 'kesalahan_sistem',
        ];
    }
}
