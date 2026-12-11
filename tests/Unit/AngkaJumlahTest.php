<?php

namespace Tests\Unit;

use App\Support\Angka;
use PHPUnit\Framework\TestCase;

/**
 * Format jumlah pesanan di struk/tiket.
 *
 * Kolom `jumlah` adalah DECIMAL(10,3). Cetak mentah menampilkan "1.000"
 * untuk SATU porsi — terbaca seribu oleh kasir dan pelanggan (bug struk
 * KB1-261210-0001). Helper ini mengunci bentuk tampilannya.
 */
class AngkaJumlahTest extends TestCase
{
    public function test_angka_bulat_tanpa_desimal(): void
    {
        $this->assertSame('1', Angka::qty('1.000'));
        $this->assertSame('12', Angka::qty(12));
        $this->assertSame('1.000', Angka::qty('1000.000'), 'Seribu porsi pakai titik ribuan, bukan desimal.');
    }

    public function test_pecahan_mempertahankan_desimal_penting(): void
    {
        $this->assertSame('1,5', Angka::qty('1.500'));
        $this->assertSame('0,25', Angka::qty(0.25));
        $this->assertSame('2,125', Angka::qty('2.125'));
    }

    public function test_null_dan_kosong_aman(): void
    {
        $this->assertSame('0', Angka::qty(null));
        $this->assertSame('0', Angka::qty(''));
    }
}
