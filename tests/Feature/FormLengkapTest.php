<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Menjamin form yang dilihat orang punya semua field yang diminta backend.
 *
 * Bug yang memancing tes ini: form "Tambah Bahan Baku" tidak punya input
 * `jenis`, padahal `BahanController::store()` mewajibkannya. Hasilnya bukan
 * pesan error yang jelas, melainkan penolakan yang selalu gagal — kasir tidak
 * pernah bisa menambah bahan, dan tidak ada field pun yang perlu diperbaiki
 * karena field-nya memang tidak ada di layar.
 *
 * Yang dibandingkan hanya field yang WAJIB, karena field opsional boleh tidak
 * ada di form. `nullable`, `sometimes`, dan `sometimes|nullable` diabaikan —
 * aturan seperti `bank` => `nullable|string` tidak pernah menolak form kosong.
 */
class FormLengkapTest extends TestCase
{
    /**
     * Key validate() per aksi controller (`App\...\BahanController@store`).
     *
     * @return array<string, list<string>>
     */
    private function validatePerAksi(): array
    {
        $hasil = [];

        foreach ($this->fileKontroler() as $path => $prefix) {
            foreach ($this->methodTerpisah(file_get_contents($path)) as $metode => $kode) {
                $wajib = array_keys($this->fieldWajib($kode));

                if ($wajib === []) {
                    continue;
                }

                $aksi = $prefix.'@'.$metode;
                $hasil[$aksi] = array_values(array_unique(array_merge($hasil[$aksi] ?? [], $wajib)));
            }
        }

        return $hasil;
    }

    /** @return array<string, string> path absolut => prefix kelas */
    private function fileKontroler(): array
    {
        $dasar = app_path('Http/Controllers');
        $kelas = 'App\\Http\\Controllers';
        $daftar = [];

        foreach (['Web', 'Api', ''] as $sub) {
            $dir = $sub === '' ? $dasar : $dasar.'/'.$sub;

            if (! is_dir($dir)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $f) {
                if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.php')) {
                    continue;
                }

                $nama = basename($f->getPathname(), '.php');
                $daftar[$f->getPathname()] = $kelas.($sub === '' ? '' : '\\'.$sub).'\\'.$nama;
            }
        }

        return $daftar;
    }

    /**
     * Pecah sumber controller jadi method public => potongan kodenya.
     *
     * Memecah per method (bukan per file) penting: satu controller punya banyak
     * aturan dengan nama field yang sama tetapi form berbeda, dan mencocokkan
     * semuanya sebagai satu blok akan menandai field yang sebenarnya ada.
     *
     * Batasnya juga memotong method private/protected. Kalau tidak, validate()
     * di dalam helper private ikut dihitung sebagai milik method public
     * sebelumnya — itulah yang membuat `PembelianController@update` sempat
     * dilaporkan butuh `items` padahal form-nya memang punya.
     *
     * @return array<string, string>
     */
    private function methodTerpisah(string $src): array
    {
        if (! preg_match_all('/\n    (?:public|private|protected) function (\w+)\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $hasil = [];
        $jumlah = count($m[1]);

        foreach ($m[1] as $i => [$nama, $offset]) {
            $akhir = $i + 1 < $jumlah ? $m[1][$i + 1][1] : strlen($src);
            $hasil[$nama] = substr($src, $offset, $akhir - $offset);
        }

        return $hasil;
    }

    /**
     * Nama field yang divalidasi di sebuah potongan kode, beserta aturannya.
     *
     * @return array<string, string>
     */
    private function fieldWajib(string $kode): array
    {
        $keluar = [];
        $offset = 0;

        while (($p = strpos($kode, 'validate(', $offset)) !== false) {
            $awal = $p + strlen('validate(');

            while ($awal < strlen($kode) && ctype_space($kode[$awal])) {
                $awal++;
            }

            if (($kode[$awal] ?? '') !== '[') {
                $offset = $p + 9;

                continue;
            }

            $akhir = $this->tutupKurungSiku($kode, $awal);

            if ($akhir === null) {
                break;
            }

            foreach ($this->keyTingkatAtas(substr($kode, $awal + 1, $akhir - $awal - 1)) as $key => $aturan) {
                if ($this->wajibIsi($aturan)) {
                    $keluar[$key] = $aturan;
                }
            }

            $offset = $akhir;
        }

        return $keluar;
    }

    /** Apakah aturan ini menolak ketiadaan nilai? */
    private function wajibIsi(string $aturan): bool
    {
        // Nilai aturan masih dibungkus tanda kutip: 'required|numeric'.
        $mentah = trim($aturan);

        if (strlen($mentah) >= 2 && $mentah[0] === "'" && substr($mentah, -1) === "'") {
            $mentah = substr($mentah, 1, -1);
        }

        $parts = array_map('trim', explode('|', $mentah));

        // Aturan implisit: `present`, `filled`, `required*`, `prohibited*`.
        foreach ($parts as $p) {
            $nama = explode(':', $p)[0];

            if ($nama === 'present' || $nama === 'filled') {
                return true;
            }

            if (str_starts_with($nama, 'required') || str_starts_with($nama, 'prohibited')) {
                return true;
            }
        }

        // sometime-s hanya mewajibkan isi JIKA field-nya ikut terkirim. Form yang
        // tidak punya field itu tidak pernah mengirimkannya, jadi tidak wajib.
        if (in_array('sometimes', $parts, true) || in_array('nullable', $parts, true)) {
            return false;
        }

        return false;
    }

    /** Indeks `]` yang menutup `[` di posisi $awal, atau null kalau tidak ketemu. */
    private function tutupKurungSiku(string $src, int $awal): ?int
    {
        $kedalaman = 0;
        $dalamString = null;
        $back = chr(92);

        for ($i = $awal; $i < strlen($src); $i++) {
            $c = $src[$i];

            if ($dalamString !== null) {
                if ($c === $back) {
                    $i++;

                    continue;
                }

                if ($c === $dalamString) {
                    $dalamString = null;
                }

                continue;
            }

            if ($c === "'" || $c === '"') {
                $dalamString = $c;

                continue;
            }

            if ($c === '[') {
                $kedalaman++;

                continue;
            }

            if ($c === ']') {
                $kedalaman--;

                if ($kedalaman === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * Key tingkat atas dari isi array rules.
     *
     * Memakai pemindai karakter, bukan regex, karena nilai aturan sering memuat
     * tanda kurung siku sendiri (`unique:bahan,kode`, `in:a,b`) yang akan
     * menyesatkan kalau diparse dengan pola sederhana.
     *
     * @return array<string, string> nama field => aturan mentahnya
     */
    private function keyTingkatAtas(string $isi): array
    {
        $keluar = [];
        $dalam = 0;
        $dalamString = null;
        $buffer = '';
        $back = chr(92);
        $panjang = strlen($isi);

        for ($i = 0; $i <= $panjang; $i++) {
            $c = $isi[$i] ?? "\n";

            if ($dalamString !== null) {
                if ($c === $back) {
                    $buffer .= $c.($isi[$i + 1] ?? '');
                    $i++;

                    continue;
                }

                if ($c === $dalamString) {
                    $dalamString = null;
                }

                $buffer .= $c;

                continue;
            }

            if ($c === "'" || $c === '"') {
                $dalamString = $c;
                $buffer .= $c;

                continue;
            }

            if ($c === '[' || $c === '(') {
                $dalam++;
                $buffer .= $c;

                continue;
            }

            if ($c === ']' || $c === ')') {
                $dalam--;
                $buffer .= $c;

                continue;
            }

            if ($dalam === 0 && $c === ',') {
                // Aturan bisa berupa string biasa, array, atau objek Rule.
                if (preg_match("/^\s*'([a-z_0-9]+(?:\.[a-z_0-9*]+)*)'\s*=>(.*)$/s", $buffer, $m)) {
                    $keluar[explode('.', $m[1])[0]] = trim($m[2]);
                }

                $buffer = '';

                continue;
            }

            $buffer .= $c;
        }

        return $keluar;
    }

    /**
     * Field yang ada di setiap blok form blade, dikunci aksi controller.
     *
     * Field yang dibuat JavaScript ikut dihitung. Baris bahan pada form
     * transfer, misalnya, tidak pernah ada di HTML statis — template literal* di dalam <script> yang menyisipkannya ke DOM saat tombol "Tambah Baris"
     * ditekan, dan browser mengirimkannya seperti input biasa. Mengabaikannya
     * akan melaporkan form transfer rusak padahal fieldnya ada.
     *
     * Yang TIDAK ikut dihitung adalah input di luar blok form, misalnya select
     * filter di header tabel. Hitungan filter bukan bagian form create.
     *
     * @return array<string, array{fields: list<string>, file: string}>
     */
    private function fieldPerAksi(): array
    {
        $namaKeAksi = [];
        foreach (Route::getRoutes() as $r) {
            if ($r->getName()) {
                $namaKeAksi[$r->getName()] = $r->getActionName();
            }
        }

        $hasil = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }

            $isi = file_get_contents($f->getPathname());
            $dariScript = $this->namaInput($this->blokScript($isi));

            foreach ($this->blokForm($isi) as $blok) {
                $aksi = $blok['route'] === null ? null : ($namaKeAksi[$blok['route']] ?? null);

                if ($aksi === null) {
                    continue;
                }

                $fields = array_merge($this->namaInput($blok['html']), $dariScript);

                $hasil[$aksi]['fields'] = array_values(array_unique(array_merge($hasil[$aksi]['fields'] ?? [], $fields)));
                $hasil[$aksi]['file'] = basename($f->getPathname());
            }
        }

        return $hasil;
    }

    /** Isi setiap <script> di halaman. */
    private function blokScript(string $html): array
    {
        preg_match_all('/<script\b.*?<\/script>/s', $html, $m);

        return $m[0];
    }

    /**
     * Nama field dari potongan HTML.
     *
     * Hanya identitas pertama yang diambil: `name="items[${rowCount}][jumlah]"`
     * dihitung sebagai `items`, sama seperti `name="jumlah[]"`.
     *
     * @return list<string>
     */
    private function namaInput(string|array $html): array
    {
        preg_match_all('/name="([a-z_0-9]+)/', implode("\n", (array) $html), $m);

        return $m[1];
    }

    /** @return list<array{route: ?string, html: string}> */
    private function blokForm(string $html): array
    {
        $blok = [];

        foreach (['<x-pos\.modal\b.*?<\/x-pos\.modal>', '<form\b.*?<\/form>'] as $pola) {
            preg_match_all('/'.$pola.'/s', $html, $m);

            foreach ($m[0] as $isi) {
                preg_match("/route\(\s*'([a-z0-9_.]+)'/", $isi, $r);
                $blok[] = ['route' => $r[1] ?? null, 'html' => $isi];
            }
        }

        return $blok;
    }

    public function test_setiap_field_yang_divalidasi_ada_di_formnya(): void
    {
        $validate = $this->validatePerAksi();
        $form = $this->fieldPerAksi();

        $ini = [];
        $terperiksa = 0;

        foreach ($validate as $aksi => $keys) {
            if (! isset($form[$aksi])) {
                // Form-nya bukan HTML biasa (dibangun JavaScript) atau tidak ada
                // sama sekali. Diuji terpisah oleh tes yang mengisi form sungguhan.
                continue;
            }

            $terperiksa++;
            $hilang = array_diff($keys, $form[$aksi]['fields']);

            if ($hilang !== []) {
                $ini[$aksi] = [
                    'form' => $form[$aksi]['file'],
                    'hilang' => array_values($hilang),
                ];
            }
        }

        $this->assertGreaterThan(
            15,
            $terperiksa,
            "Hanya {$terperiksa} form yang terperiksa — pemecahan blok form kemungkinan gagal diam-diam.",
        );

        $this->assertSame(
            [],
            $ini,
            "Ada field yang diminta backend tapi tidak ada di form:\n"
            .collect($ini)->map(fn ($d, $aksi) => "  {$aksi} (form: {$d['form']}) -> ".implode(', ', $d['hilang']))->implode("\n"),
        );
    }
}