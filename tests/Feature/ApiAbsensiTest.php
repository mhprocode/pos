<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiAbsensiTest extends TestCase
{
    protected Pengguna $kasir;
    protected Outlet $outlet;
    protected Shift $shift;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasir = Pengguna::where('username', 'kasir1')->first();
        $this->outlet = Outlet::where('kode', 'KB1')->first();
        $this->shift = Shift::where('outlet_id', $this->outlet->id)->where('nama', 'Pagi')->first();
        $this->token = $this->kasir->createToken('DeviceAbsen')->plainTextToken;

        // Bersihkan absensi hari ini khusus untuk karyawan uji agar test independen
        $tglBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        DB::table('absensi')
            ->where('karyawan_id', $this->kasir->karyawan_id)
            ->where('tanggal', $tglBisnis)
            ->delete();
    }

    /** Payload lokasi "di dalam outlet" — koordinat outlet itu sendiri. */
    private function lokasiDalam(): array
    {
        return [
            'latitude' => (float) $this->outlet->latitude,
            'longitude' => (float) $this->outlet->longitude,
        ];
    }

    /** Payload lokasi jauh (~5 km ke selatan) — pasti melewati radius apa pun. */
    private function lokasiLuar(): array
    {
        return [
            'latitude' => (float) $this->outlet->latitude - 0.045,
            'longitude' => (float) $this->outlet->longitude,
        ];
    }

    public function test_kasir_dapat_clock_in(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'jam_masuk',
                'menit_telat',
                'pesan',
            ]);
    }

    public function test_kasir_tidak_dapat_clock_in_dua_kali(): void
    {
        // Clock in pertama
        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam());

        // Clock in kedua pada shift yang sama harus ditolak
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam());

        $response->assertStatus(422)
            ->assertJson([
                'kode' => 'sudah_clock_in',
            ]);
    }

    public function test_kasir_dapat_clock_out(): void
    {
        // Clock in dulu
        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam());

        // Clock out
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-out', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'jam_pulang',
                'menit_pulang_cepat',
                'menit_lembur',
                'pesan',
            ]);

        // Jejak keluar juga tersimpan — dua peristiwa, dua bukti audit.
        $tglBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $baris = DB::table('absensi')
            ->where('karyawan_id', $this->kasir->karyawan_id)
            ->where('tanggal', $tglBisnis)
            ->where('shift_id', $this->shift->id)
            ->first();
        $this->assertNotNull($baris->latitude_keluar);
        $this->assertNotNull($baris->jarak_keluar_m);
    }

    public function test_clock_in_ditolak_tanpa_koordinat(): void
    {
        // GPS mati / izin lokasi ditolak = tidak ada lagi mode legacy.
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment(['pesan' => 'Aktifkan layanan lokasi (GPS) lalu izinkan aplikasi mengambil lokasi — absen masuk wajib melacak lokasi.']);
    }

    public function test_clock_in_ditolak_di_luar_radius(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiLuar());

        $response->assertStatus(422)
            ->assertJsonStructure(['pesan', 'jarak_meter', 'radius_meter']);

        // Penolakan tidak boleh meninggalkan baris absensi.
        $tglBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $this->assertDatabaseMissing('absensi', [
            'karyawan_id' => $this->kasir->karyawan_id,
            'tanggal' => $tglBisnis,
            'shift_id' => $this->shift->id,
        ]);
    }

    public function test_jejak_lokasi_tersimpan_saat_clock_in(): void
    {
        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam())
            ->assertStatus(200);

        $tglBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $baris = DB::table('absensi')
            ->where('karyawan_id', $this->kasir->karyawan_id)
            ->where('tanggal', $tglBisnis)
            ->where('shift_id', $this->shift->id)
            ->first();

        $this->assertNotNull($baris);
        $this->assertEqualsWithDelta((float) $this->outlet->latitude, (float) $baris->latitude_masuk, 0.0001);
        $this->assertEqualsWithDelta((float) $this->outlet->longitude, (float) $baris->longitude_masuk, 0.0001);
        $this->assertLessThanOrEqual(5.0, (float) $baris->jarak_masuk_m, 'Jarak dari titik outlet harus tersimpan nyaris nol.');
    }

    public function test_clock_out_ditolak_di_luar_radius(): void
    {
        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-in', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiDalam())
            ->assertStatus(200);

        // Pulang dari ~5 km jauhnya harus ditolak; jam pulang tidak boleh terisi.
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/absensi/clock-out', [
                'shift_id' => $this->shift->id,
            ] + $this->lokasiLuar());

        $response->assertStatus(422);

        $tglBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $clockOut = DB::table('absensi')
            ->where('karyawan_id', $this->kasir->karyawan_id)
            ->where('tanggal', $tglBisnis)
            ->where('shift_id', $this->shift->id)
            ->value('clock_out');
        $this->assertNull($clockOut, 'Clock-out di luar radius tidak boleh menggeser jam pulang.');
    }

    public function test_kasir_dapat_melihat_status_absen_hari_ini(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/absensi/hari-ini');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'tanggal_bisnis',
                'absensi_hari_ini',
                'riwayat_singkat',
            ]);
    }
}
