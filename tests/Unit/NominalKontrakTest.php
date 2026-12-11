<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use PHPUnit\Framework\TestCase;

/**
 * Kontrak parsing nominal, sisi PHP.
 *
 * Kasus dibaca dari tests/Dukungan/nominal.json — file yang sama dipakai
 * tests/js/format.test.mjs. Kalau cleanNumber() atau parseNominal() berubah
 * aturan tanpa sisi lain, salah satu dari dua tes itu wajib gagal.
 *
 * Parser ini menentukan angka yang benar-benar disimpan: harga bahan, gaji,
 * modal kas, nominal promo, uang diterima kasir. Salah baca satu pemisah dan
 * nilainya berubah seribu kali tanpa ada pesan apa pun.
 */
class NominalKontrakTest extends TestCase
{
    private function bersihkan(mixed $masukan): mixed
    {
        return (new class extends Controller
        {
            public function panggil(mixed $v): mixed
            {
                return $this->cleanNumber($v);
            }
        })->panggil($masukan);
    }

    private function kasus(): array
    {
        $path = __DIR__.'/../Dukungan/nominal.json';
        $isi = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $isi['kasus'];
    }

    public function test_menikuti_kontrak_bersama_dengan_javascript(): void
    {
        $kasus = $this->kasus();

        $this->assertNotEmpty($kasus, 'Fixture nominal.json kosong — tes ini jadi tidak berarti.');

        foreach ($kasus as $baris) {
            $hasil = $this->bersihkan($baris['masuk']);

            if ($baris['keluar'] === null) {
                $this->assertNull($hasil, "\"{$baris['masuk']}\" seharusnya null, dapat ".var_export($hasil, true));

                continue;
            }

            $this->assertEqualsWithDelta(
                $baris['keluar'],
                (float) $hasil,
                0.0000001,
                "\"{$baris['masuk']}\" seharusnya {$baris['keluar']}, dapat ".var_export($hasil, true),
            );
        }
    }

    /**
     * Teks yang bukan angka harus dikembalikan apa adanya supaya aturan
     * `numeric` yang menolak — bukan diam-diam menjadi 0.
     */
    public function test_teks_bukan_angka_dikembalikan_apa_adanya(): void
    {
        foreach (['abc', 'seratus ribu', '--', '.', 'Rp 1.000,-'] as $teks) {
            $hasil = $this->bersihkan($teks);

            $this->assertIsString(
                $hasil,
                "\"{$teks}\" seharusnya tetap string agar validasi menolak, dapat ".var_export($hasil, true),
            );
        }
    }

    /** Angka dan null tidak boleh disentuh — keduanya sudah final. */
    public function test_nilai_yang_sudah_angka_dikembalikan_apa_adanya(): void
    {
        $this->assertNull($this->bersihkan(null));
        $this->assertSame(50000.0, (float) $this->bersihkan(50000.0));
        $this->assertSame(1500.5, (float) $this->bersihkan(1500.5));
    }
}