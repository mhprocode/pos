<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\GaleriLanding;
use App\Models\KategoriProduk;
use App\Models\Outlet;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use App\Support\Angka;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Halaman depan publik (tanpa login): menu, harga, outlet, dan jam buka.
 *
 * Halaman ini menjawab tiga pertanyaan pelanggan — jual apa, berapa harganya,
 * buka di mana dan jam berapa — tanpa memakai data transaksi dan tanpa
 * menerima pesanan. Owner/admin yang sudah masuk diarahkan ke dashboard
 * supaya alamat "/" tetap berguna sebagai pintu masuk kerja.
 */
class LandingController extends Controller
{
    /** Urutan hari untuk meringkas jam buka (1 = Senin). */
    private const HARI_URUTAN = [
        'Senin' => 1,
        'Selasa' => 2,
        'Rabu' => 3,
        'Kamis' => 4,
        'Jumat' => 5,
        'Sabtu' => 6,
        'Minggu' => 7,
    ];

    private const HARI_SCHEMA = [
        'Senin' => 'Monday',
        'Selasa' => 'Tuesday',
        'Rabu' => 'Wednesday',
        'Kamis' => 'Thursday',
        'Jumat' => 'Friday',
        'Sabtu' => 'Saturday',
        'Minggu' => 'Sunday',
    ];

    public function index()
    {
        if ($user = Auth::user()) {
            return redirect()->to($user->isKasir() ? route('web.pos.index') : route('web.dashboard'));
        }

        $outlets = Outlet::with('outletTimes')->where('aktif', true)->orderBy('kode')->get();

        $waktu = $this->waktuSekarang();
        $menu = $this->susunMenu($outlets);
        $galeriMenu = GaleriLanding::where('aktif', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        return view('landing.index', [
            'outlets' => $outlets->map(fn (Outlet $outlet) => $this->outletPublik($outlet, $waktu)),
            'menu' => $menu['grup'],
            'galeriMenu' => $galeriMenu,
            'jumlahMenu' => $menu['jumlah'],
            'hargaMin' => $menu['harga_min'],
            'hargaMax' => $menu['harga_max'],
            'adaHargaBerbeda' => $menu['ada_harga_berbeda'],
            'skema' => $this->skemaTerstruktur($outlets),
        ]);
    }

    /**
     * Menu aktif dikelompokkan mengikuti urutan kategori master.
     *
     * Produk yang tidak dijual di outlet aktif mana pun disembunyikan, dan
     * harga yang berbeda antar outlet ditampilkan sebagai "mulai dari" supaya
     * halaman ini tidak pernah menjanjikan harga yang bukan harga di outlet.
     */
    private function susunMenu(Collection $outlets): array
    {
        $produk = Produk::with([
            'grupOpsi' => fn ($query) => $query->where('aktif', true)->orderBy('urutan'),
            'grupOpsi.opsi' => fn ($query) => $query->where('aktif', true)->orderBy('urutan'),
        ])
            ->where('aktif', true)
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get();

        $petaOutlet = ProdukOutlet::whereIn('outlet_id', $outlets->pluck('id'))
            ->whereIn('produk_id', $produk->pluck('id_produk'))
            ->get()
            ->groupBy('produk_id');

        $baris = [];
        foreach ($produk as $item) {
            $harga = $this->hargaEfektif($item, $petaOutlet->get($item->id_produk) ?? collect());

            if ($harga === []) {
                continue;
            }

            $hargaMin = min($harga);
            $hargaMax = max($harga);
            $opsi = $this->opsiProduk($item);

            $baris[] = [
                'kategori_id' => $item->kategori_id,
                'nama' => $item->nama,
                // Path foto publik dari master produk; null bila belum dipasang.
                'foto' => $item->foto,
                'harga_tampil' => $hargaMin < $hargaMax
                    ? 'mulai '.Angka::rupiah($hargaMin)
                    : Angka::rupiah($hargaMin),
                'harga_min' => $hargaMin,
                'harga_max' => $hargaMax,
                // Teks gabungan untuk pencarian di sisi klien; view hanya
                // memakai 'opsi' untuk tampilannya.
                'cari' => Str::lower($item->nama.' '.$this->opsiTeks($opsi)),
                'opsi' => $opsi,
            ];
        }

        $kategori = KategoriProduk::orderBy('urutan')->get();
        $perKategori = collect($baris)->groupBy('kategori_id');

        $grup = [];
        foreach ($kategori as $kat) {
            $isi = $perKategori->get($kat->id);
            if ($isi && $isi->isNotEmpty()) {
                $grup[] = $this->grupMenu($kat->nama, $isi);
            }
        }

        // Produk yang kategori induknya sudah dihapus tetap tampil, tidak
        // hilang diam-diam dari halaman.
        $sisa = $perKategori->except($kategori->pluck('id')->all())->flatten(1)->values();
        if ($sisa->isNotEmpty()) {
            $grup[] = $this->grupMenu('Menu Lainnya', $sisa);
        }

        $semuaHarga = collect($baris);

        return [
            'grup' => $grup,
            'jumlah' => count($baris),
            'harga_min' => $semuaHarga->min('harga_min'),
            'harga_max' => $semuaHarga->max('harga_max'),
            'ada_harga_berbeda' => $semuaHarga->contains(fn ($b) => $b['harga_min'] < $b['harga_max']),
        ];
    }

    /**
     * Harga jual yang benar-benar berlaku di tiap outlet: harga khusus outlet
     * bila ada, kalau tidak harga dasar produk. Produk yang ditandai tidak
     * tersedia atau habis manual tidak ikut dihitung; produk yang belum
     * dipetakan ke outlet mana pun tetap tampil dengan harga dasarnya supaya
     * master data yang belum lengkap tidak menyembunyikan menu.
     *
     * @return list<float> harga per outlet yang menjual produk ini
     */
    private function hargaEfektif(Produk $produk, Collection $peta): array
    {
        if ($peta->isEmpty()) {
            return [(float) $produk->harga_jual];
        }

        return $peta
            ->filter(fn (ProdukOutlet $baris) => $baris->tersedia && ! $baris->habis_manual)
            ->map(fn (ProdukOutlet $baris) => (float) ($baris->harga_jual ?? $produk->harga_jual))
            ->values()
            ->all();
    }

    /**
     * Satu blok menu: nama kategori, jangkar (#slug) untuk navigasi, dan
     * produknya. Jangkar dibuat dari nama supaya tautan "loncat ke kategori"
     * tetap punya makna ketika nama kategori berubah.
     */
    private function grupMenu(string $nama, Collection $produk): array
    {
        return [
            'nama' => $nama,
            'slug' => Str::slug($nama) ?: 'menu',
            'produk' => $produk->values()->all(),
        ];
    }

    /**
     * Pilihan & tambahan per produk, langsung dari master opsi dan tetap
     * berbentuk data — bukan satu kalimat yang diratat di view.
     *
     * Dulu semua opsi diratakan jadi teks ("Level Pedas: Sedang / Pedas
     * Banget · Tambahan: …"), yang di layar jadi satu baris panjang tanpa
     * batas. Sekarang tiap grup jadi blok sendiri supaya view bisa
     * menampilkan tiap pilihan sebagai label tersendiri.
     *
     * @return list<array{nama: string, tipe: string, isi: list<string>}>
     */
    private function opsiProduk(Produk $produk): array
    {
        $grup = [];

        foreach ($produk->grupOpsi as $grupOpsi) {
            $isi = $grupOpsi->tipe === 'tambahan'
                ? $grupOpsi->opsi
                    ->filter(fn ($opsi) => (float) $opsi->harga_tambah > 0)
                    ->map(fn ($opsi) => $opsi->nama.' +'.Angka::rupiah($opsi->harga_tambah))
                    ->values()
                    ->all()
                : $grupOpsi->opsi->pluck('nama')->all();

            if ($isi === []) {
                continue;
            }

            $grup[] = [
                'nama' => $grupOpsi->tipe === 'tambahan' ? 'Tambahan' : $grupOpsi->nama,
                'tipe' => $grupOpsi->tipe,
                'isi' => $isi,
            ];
        }

        return $grup;
    }

    /** Gabungan teks semua opsi — hanya untuk pencarian di sisi klien. */
    private function opsiTeks(array $grup): string
    {
        $teks = [];

        foreach ($grup as $baris) {
            $teks[] = $baris['nama'].' '.implode(' ', $baris['isi']);
        }

        return implode(' ', $teks);
    }

    private function outletPublik(Outlet $outlet, array $waktu): array
    {
        $telepon = trim((string) $outlet->no_telepon);

        return [
            'nama' => $outlet->nama,
            // Jangkar untuk pita outlet di atas dan tautan dari kartu: kode
            // outlet dipakai karena sudah dijamin unik, slug nama belum.
            'anchor' => 'outlet-'.(Str::slug((string) $outlet->kode) ?: $outlet->id),
            'alamat' => $outlet->alamat,
            'telepon' => $telepon !== '' ? $telepon : null,
            'telepon_tautan' => $telepon !== '' ? 'tel:'.preg_replace('/[^0-9+]/', '', $telepon) : null,
            'whatsapp' => $this->tautanWhatsapp($telepon),
            'peta' => $this->tautanPeta($outlet),
            'jam' => $this->ringkasJam($outlet),
            'status' => $this->statusBuka($outlet, $waktu),
        ];
    }

    /**
     * Jam & hari "sekarang" menurut server basis data.
     *
     * Seluruh jam bisnis di sistem ini — nomor struk, absensi, tanggal bisnis —
     * memakai koneksi MySQL dengan zona +07:00 (DB_TIMEZONE), sedangkan zona
     * aplikasi (config/app.php) masih UTC. Halaman pelanggan harus memakai jam
     * yang sama dengan struk; kalau memakai now() PHP, status "Buka sekarang"
     * meleset tujuh jam.
     *
     * @return array{hari: string, jam: string}
     */
    private function waktuSekarang(): array
    {
        $waktu = (string) DB::selectOne('select now() as waktu')->waktu;
        $hariInggris = Carbon::parse($waktu)->format('l');

        return [
            'hari' => array_search($hariInggris, self::HARI_SCHEMA, true) ?: 'Senin',
            'jam' => substr($waktu, 11, 5),
        ];
    }

    /** Jam buka diringkas per rentang hari yang jamnya sama — seperti papan nama toko. */
    private function ringkasJam(Outlet $outlet): array
    {
        $times = $outlet->outletTimes
            ->sortBy(fn ($t) => self::HARI_URUTAN[$t->hari] ?? 99)
            ->values();

        $rentang = [];
        foreach ($times as $t) {
            if (! isset(self::HARI_URUTAN[$t->hari])) {
                continue;
            }

            $kunci = $t->status ? $this->jam($t->waktu_buka).'-'.$this->jam($t->waktu_tutup) : 'tutup';
            $index = array_key_last($rentang);

            if ($index !== null && $rentang[$index]['kunci'] === $kunci) {
                $rentang[$index]['selesai'] = $t->hari;

                continue;
            }

            $rentang[] = [
                'kunci' => $kunci,
                'mulai' => $t->hari,
                'selesai' => $t->hari,
                'buka' => $this->jam($t->waktu_buka),
                'tutup' => $this->jam($t->waktu_tutup),
                'status' => (bool) $t->status,
            ];
        }

        return array_map(fn ($r) => [
            'hari' => $r['mulai'] === $r['selesai'] ? $r['mulai'] : $r['mulai'].'–'.$r['selesai'],
            'jam' => $r['status'] ? $r['buka'].'–'.$r['tutup'] : null,
        ], $rentang);
    }

    /** Status buka saat halaman dibuka, dihitung dari jam server (WIB). */
    private function statusBuka(Outlet $outlet, array $waktu): ?array
    {
        $hariIni = $outlet->outletTimes->firstWhere('hari', $waktu['hari']);

        if (! $hariIni) {
            return null;
        }

        if (! $hariIni->status) {
            return ['buka' => false, 'label' => 'Tutup hari ini', 'detail' => null];
        }

        $buka = $this->jam($hariIni->waktu_buka);
        $tutup = $this->jam($hariIni->waktu_tutup);
        $sekarang = $waktu['jam'];

        // Jam tutup yang lebih kecil dari jam buka berarti shift melewati
        // tengah malam (mis. 16:00–00:00), jadi perbandingannya dibalik.
        $terbuka = $buka <= $tutup
            ? $sekarang >= $buka && $sekarang < $tutup
            : $sekarang >= $buka || $sekarang < $tutup;

        return [
            'buka' => $terbuka,
            'label' => $terbuka ? 'Buka sekarang' : 'Tutup',
            'detail' => $terbuka ? 'tutup '.$tutup : 'buka '.$buka,
        ];
    }

    private function tautanPeta(Outlet $outlet): ?string
    {
        $tujuan = $outlet->latitude && $outlet->longitude
            ? $outlet->latitude.','.$outlet->longitude
            : $outlet->alamat;

        return $tujuan ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($tujuan) : null;
    }

    private function tautanWhatsapp(string $telepon): ?string
    {
        $angka = preg_replace('/\D+/', '', $telepon);

        if ($angka === '') {
            return null;
        }

        if (str_starts_with($angka, '0')) {
            $angka = '62'.substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62'.$angka;
        }

        return 'https://wa.me/'.$angka;
    }

    /** Data terstruktur schema.org agar Google mengenali outlet & jam bukanya. */
    private function skemaTerstruktur(Collection $outlets): array
    {
        $graph = [];

        foreach ($outlets as $outlet) {
            $jam = $outlet->outletTimes
                ->filter(fn ($t) => $t->status && isset(self::HARI_SCHEMA[$t->hari]))
                ->map(fn ($t) => [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => 'https://schema.org/'.self::HARI_SCHEMA[$t->hari],
                    'opens' => $this->jam($t->waktu_buka),
                    'closes' => $this->jam($t->waktu_tutup),
                ])
                ->values()
                ->all();

            $graph[] = array_filter([
                '@type' => 'Restaurant',
                'name' => $outlet->nama,
                'servesCuisine' => 'Kebab',
                'address' => $outlet->alamat
                    ? ['@type' => 'PostalAddress', 'streetAddress' => $outlet->alamat]
                    : null,
                'telephone' => $outlet->no_telepon ?: null,
                'openingHoursSpecification' => $jam !== [] ? $jam : null,
            ]);
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    private function jam(?string $waktu): string
    {
        return substr((string) $waktu, 0, 5);
    }
}
