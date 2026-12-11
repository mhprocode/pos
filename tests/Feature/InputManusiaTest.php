<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use PHPUnit\Framework\TestCase;

/**
 * Cara manusia benar-benar mengetik angka.
 *
 * `cleanNumber()` dipakai enam controller untuk membersihkan input sebelum
 * divalidasi: bahan, biaya, karyawan, kas shift, dan pengaturan. Kalau salah
 * di sini, angka tersimpan salah sementara tampilannya tetap normal — termasuk
 * di slip gaji dan rekap kas.
 */
class InputManusiaTest extends TestCase
{
    /** Panggil protected cleanNumber() lewat kelas turunan konkret. */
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

    public function test_angka_polos_dan_desimal(): void
    {
        $this->assertSame(150000.0, $this->bersihkan('150000'));
        $this->assertSame(150000.5, $this->bersihkan('150000.50'));
        $this->assertSame(150000.5, $this->bersihkan('150000,50'));
    }

    public function test_ribuan_dengan_titik(): void
    {
        $this->assertSame(150000.0, $this->bersihkan('150.000'));
        $this->assertSame(1500000.0, $this->bersihkan('1.500.000'));
        $this->assertSame(1234567.89, $this->bersihkan('1.234.567,89'));
    }

    public function test_ribuan_dengan_koma_ala_inggris(): void
    {
        $this->assertSame(150000.0, $this->bersihkan('150,000'));
        $this->assertSame(1500000.0, $this->bersihkan('1,500,000'));
    }

    public function test_dengan_awalan_rp(): void
    {
        $this->assertSame(150000.0, $this->bersihkan('Rp 150.000'));
        $this->assertSame(1500000.0, $this->bersihkan('Rp1500000'));
        $this->assertSame(1500000.5, $this->bersihkan('rp 1.500.000,50'));
    }

    public function test_dengan_spandan_kosong(): void
    {
        $this->assertSame(150000.0, $this->bersihkan('Rp 150.000'));
        $this->assertSame(150000.0, $this->bersihkan('  Rp  150.000  '));
        $this->assertSame(150000.0, $this->bersihkan('IDR 150.000'));
    }

    public function test_nol_dan_negatif(): void
    {
        $this->assertSame(0.0, $this->bersihkan('0'));
        $this->assertSame(-5000.0, $this->bersihkan('-5.000'));
        $this->assertSame(-5000.0, $this->bersihkan('-Rp 5.000'));
    }

    public function test_kosong_jadi_null(): void
    {
        $this->assertNull($this->bersihkan(null));
        $this->assertNull($this->bersihkan(''));
        $this->assertNull($this->bersihkan('   '));
        // Hanya "Rp" tanpa angka bukan angka.
        $this->assertNull($this->bersihkan('Rp'));
    }

    public function test_bukan_angka_dikembalikan_apa_adanya(): void
    {
        // Validasi di controller yang menolak, bukan di sini.
        $this->assertSame('abc', $this->bersihkan('abc'));
        $this->assertSame('12abc', $this->bersihkan('12abc'));
    }
}