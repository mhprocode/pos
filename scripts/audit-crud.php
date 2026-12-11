<?php

/**
 * Audit kelengkapan CRUD per tabel.
 *
 * Versi pertama salah karena menebak "controller" dari nama tabel: `outlet`
 * dan `pengguna` jelas punya route (lewat PengaturanController) tapi tidak
 * punya OutletController, jadi keduanya dilaporkan sebagai "tanpa route".
 * Versi ini membaca file controller sungguhan lalu mencocokkan nama tabel
 * di dalam method yang dipanggil route — itu bukti, bukan tebakan.
 *
 * Jalankan: php scripts/audit-crud.php
 */
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$root = dirname(__DIR__);

/** Baca seluruh source PHP/Blade/JS aplikasi sebagai satu teks. */
function semuaSource(string $root): string
{
    $teks = '';
    foreach (['app', 'resources/views', 'resources/js', 'database'] as $dir) {
        $path = $root.'/'.$dir;
        if (! is_dir($path)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $f) {
            if (in_array($f->getExtension(), ['php', 'js'], true)) {
                $teks .= file_get_contents($f->getPathname())."\n";
            }
        }
    }
    return $teks;
}

/** Isi method controller sebagai teks (dari tanda { sampai kolom kurung kurawal seimbang). */
function isiMethod(string $kode, string $namaMethod): string
{
    $pos = strpos($kode, 'function '.$namaMethod.'(');
    if ($pos === false) {
        return '';
    }
    $awal = strpos($kode, '{', $pos);
    if ($awal === false) {
        return '';
    }
    $depth = 0;
    $len = strlen($kode);
    for ($i = $awal; $i < $len; $i++) {
        if ($kode[$i] === '{') {
            $depth++;
        } elseif ($kode[$i] === '}') {
            $depth--;
            if ($depth === 0) {
                return substr($kode, $awal, $i - $awal + 1);
            }
        }
    }
    return '';
}

// --- Tabel aplikasi (bukan infrastruktur Laravel) ---
$infrastruktur = [
    'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations',
    'password_reset_tokens', 'sessions', 'personal_access_tokens', 'users',
];

$semua = DB::select(
    "SELECT TABLE_NAME n FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME"
);

$tabel = [];
foreach ($semua as $t) {
    if (in_array($t->n, $infrastruktur, true)) {
        continue;
    }
    try {
        $jumlah = DB::table($t->n)->count();
    } catch (\Throwable $e) {
        $jumlah = -1; // view atau tabel tanpa hak baca
    }
    $tabel[$t->n] = $jumlah;
}

// --- Model -> nama tabel ---
// Controller nyaris selalu memakai Eloquent ("BiayaOperasional::create"), bukan
// DB::table('biaya_operasional'). Tanpa peta ini, semua method store/update/
// destroy salah dilaporkan "tidak menyentuh tabel".
$alias = [];
foreach (glob($root.'/app/Models/*.php') as $file) {
    $kode = file_get_contents($file);
    $kelas = basename($file, '.php');
    if (preg_match('/\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $kode, $m)) {
        $alias[$m[1]][] = $kelas;
        continue;
    }
    // Tanpa $table eksplisit, Laravel memakai snake_case dari nama kelas.
    $default = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $kelas));
    if (array_key_exists($default, $tabel)) {
        $alias[$default][] = $kelas;
    }
}

// --- Route -> method controller -> isi method ---
$sentuh = [];   // tabel => ['C'=>n, 'R'=>n, 'U'=>n, 'D'=>n]
$detail = [];   // tabel => [route,...]
$cacheKode = [];

foreach (Route::getRoutes() as $r) {
    $aksi = $r->getActionName();               // mis. App\Http\Controllers\Web\BahanController@data
    if (! str_contains($aksi, '@')) {
        continue;
    }
    [$kelas, $method] = explode('@', $aksi, 2);
    if (! str_starts_with($kelas, 'App\\')) {
        continue;
    }
    // App\Http\Controllers\Web\BahanController -> app/Http/Controllers/Web/BahanController.php
$file = $root.'/app/'.str_replace('\\', '/', substr($kelas, strlen('App\\'))).'.php';
    if (! is_file($file)) {
        continue;
    }
    $cacheKode[$file] ??= file_get_contents($file);
    $isi = isiMethod($cacheKode[$file], $method);
    if ($isi === '') {
        continue;
    }

    foreach (array_keys($tabel) as $nama) {
        $pola = '/\b'.preg_quote($nama, '/').'\b/i';
        $sentuhTabel = preg_match($pola, $isi) === 1;

        // discharged lewat model: BiayaOperasional::create() -> biaya_operasional
        $sentuhModel = false;
        foreach ($alias[$nama] ?? [] as $model) {
            if (preg_match('/\b'.preg_quote($model, '/').'\b/', $isi)) {
                $sentuhModel = true;
                break;
            }
        }

        if (! $sentuhTabel && ! $sentuhModel) {
            continue;
        }
        $m = $r->methods();
        $m = array_values(array_diff($m, ['HEAD', 'OPTIONS']));
        foreach ($m as $metode) {
            $huruf = match ($metode) {
                'GET', 'HEAD' => 'R',
                'POST' => 'C',
                'PUT', 'PATCH' => 'U',
                'DELETE' => 'D',
                default => '?',
            };
            $sentuh[$nama][$huruf] = ($sentuh[$nama][$huruf] ?? 0) + 1;
            $detail[$nama][] = $metode.' /'.$r->uri();
        }
    }
}

$sumber = semuaSource($root);

// --- Golongkan tabel ---
$junction = [
    'pembelian_item', 'pesanan_item', 'pesanan_item_opsi', 'pesanan_item_tanpa',
    'produk_outlet', 'resep_produk', 'stok_bahan', 'stok_shift_detail',
    'penggajian_detail', 'komponen_paket', 'opsi_bahan', 'outlet_time',
    'penomoran_struk', 'mutasi_stok', 'log_aktivitas',
];

$lengkap = $sebagian = $tidak = [];

foreach ($tabel as $nama => $jumlah) {
    $ada = $sentuh[$nama] ?? [];
    $adaC = isset($ada['C']);
    $adaR = isset($ada['R']);
    $adaU = isset($ada['U']);
    $adaD = isset($ada['D']);
    $kedua = $adaC && $adaR;

    if ($junction && in_array($nama, $junction, true)) {
        continue;
    }
    if ($kedua && $adaU && $adaD) {
        $lengkap[] = $nama;
    } elseif ($adaR || $adaC) {
        $sebagian[] = $nama;
    } else {
        $tidak[] = $nama;
    }
}

printf("Tabel bisnis          : %d\n", count($tabel));
printf("CRUD lengkap (C/R/U/D) : %d\n", count($lengkap));
printf("CRUD sebagian/t readership saja : %d\n", count($sebagian));
printf("TIDAK ada route       : %d\n", count($tidak));
printf("Junction/child (wajar tanpa CRUD): %d\n\n", count($junction));

echo "=== CRUD LENGKAP ===\n";
foreach ($lengkap as $n) {
    $d = array_unique($detail[$n] ?? []);
    printf("  %-22s %6d baris | %d route\n", $n, $tabel[$n], count($d));
}

echo "\n=== CRUD SEBAGIAN (hanya baca / hanya tambah) ===\n";
foreach ($sebagian as $n) {
    $ada = $sentuh[$n] ?? [];
    $huruf = '';
    foreach (['R' => 'baca', 'C' => 'tambah', 'U' => 'ubah', 'D' => 'hapus'] as $k => $label) {
        $huruf .= isset($ada[$k]) ? " $label" : '';
    }
    printf("  %-22s %6d baris | ada:%s\n", $n, $tabel[$n], $huruf);
    foreach (array_unique($detail[$n] ?? []) as $r) {
        printf("        %s\n", $r);
    }
}

echo "\n=== TIDAK ADA ROUTE (hanya bisa diubah lewat SQL) ===\n";
foreach ($tidak as $n) {
    $dipakai = preg_match('/\b'.preg_quote($n, '/').'\b/i', $sumber) ? 'dipakai SP/query' : 'TIDAK terpakai';
    printf("  %-22s %6d baris | %s\n", $n, $tabel[$n], $dipakai);
}

exit(0);