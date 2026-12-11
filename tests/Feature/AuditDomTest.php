<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Audit DOM otomatis.
 *
 * Status 200 tidak menjamin halaman benar: id yang dobel membuat row-action
 * menyasar elemen keliru, form tanpa token CSRF ditolak server, tautan mati
 * membuat kasir mengira tombolnya rusak, dan input tanpa label tidak bisa
 * dipakai screen reader maupun diklik labelnya.
 *
 * Yang TIDAK bisa dicek di sini: elemen yang meluber saat dirender (butuh
 * mesin layout). Itu tetap perlu dicek manual di browser pada viewport ponsel.
 */
class AuditDomTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();

        $this->simpanStok();

        $this->tanpaKunciUntukSemua(
            \App\Models\Pengguna::where('peran', '!=', 'kasir')->get()->all()
        );
    }

    use \Tests\Concerns\BukaKunciOutlet;
    /**
     * Semua halaman telah berhasil dimigrasikan ke komponen x-pos.* dan kelas .pos-*.
     * Tidak ada lagi halaman yang menggunakan markup warisan.
     */
    private const MENUNGGU_MIGRASI = [];


    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    /** @return array{0: DOMXPath, 1: DOMDocument} */
    private function dom(string $url): array
    {
        $res = $this->actingAs($this->owner())->get($url);
        $res->assertStatus(200);

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$res->getContent());
        libxml_clear_errors();

        return [new DOMXPath($doc), $doc];
    }

    /** Halaman yang sudah migrasi = tidak ada di allowlist. */
    private function sudahMigrasi(string $url): bool
    {
        foreach (self::MENUNGGU_MIGRASI as $pola) {
            if ($pola === $url || fnmatch($pola, $url)) {
                return false;
            }
        }

        return true;
    }

    public function test_tidak_ada_id_duplikat(): void
    {
        $problem = [];

        foreach ($this->urls() as $url) {
            [$xp] = $this->dom($url);

            $hitung = [];
            foreach ($xp->query('//*[@id]') as $el) {
                $id = $el->getAttribute('id');
                $hitung[$id] = ($hitung[$id] ?? 0) + 1;
            }
            foreach ($hitung as $id => $n) {
                if ($n > 1) {
                    $problem[] = $url.' → id "'.$id.'" x'.$n;
                }
            }
        }

        $this->assertSame([], $problem, "ID duplikat:\n - ".implode("\n - ", $problem));
    }

    public function test_form_post_selalu_punya_token_csrf(): void
    {
        $problem = [];

        foreach ($this->urls() as $url) {
            [$xp] = $this->dom($url);

            foreach ($xp->query('//form') as $form) {
                // <form> tanpa atribut method dianggap POST. Secara HTML
                // standarnya GET, tapi di aplikasi ini form tanpa method
                // hampir selalu bermaksud mengirim, dan audit ini hanya melihat
                // HTML — bukan niat di baliknya. Jadi form GET harus menyebut
                // method="get" secara eksplisit.
                $method = strtolower($form->getAttribute('method') ?: 'post');
                if ($method === 'get') {
                    continue;
                }
                // Form yang diserialisasi lewat JS (fetch/FormData) boleh tanpa
                // token di markup karena header X-CSRF yang mengawalinya.
                $adaToken = $xp->query('.//input[@name="_token"]', $form)->length > 0;
                $adaAjax = $form->getAttribute('data-ajax-form') !== ''
                    || $form->getAttribute('data-remote') !== '';
                if (! $adaToken && ! $adaAjax) {
                    $problem[] = $url.' → form '.$form->getAttribute('action');
                }
            }
        }

        $this->assertSame([], $problem, "Form tanpa CSRF:\n - ".implode("\n - ", $problem));
    }

    public function test_tidak_ada_tautan_mati(): void
    {
        $problem = [];

        foreach ($this->urls() as $url) {
            [$xp] = $this->dom($url);

            foreach ($xp->query('//a[not(@href)] | //a[@href="#"] | //a[@href=""]') as $a) {
                /** @var DOMElement $a */
                // <a href="#"> yang diisi dinamis setelah aksi (mis. tombol
                // "lihat struk" yang baru punya URL setelah pembayaran)
                // ditandai dengan data-* supaya tidak dianggap tautan mati.
                if ($a->hasAttribute('data-diisi-dinamis')) {
                    continue;
                }
                $teks = trim(preg_replace('/\s+/', ' ', $a->textContent));
                $problem[] = $url.' → <a> "'.$teks.'"';
            }
        }

        $this->assertSame([], $problem, "Tautan mati:\n - ".implode("\n - ", $problem));
    }

    public function test_input_memiliki_label_yang_bisa_dibaca(): void
    {
        $problem = [];

        foreach ($this->urls() as $url) {
            if (! $this->sudahMigrasi($url)) {
                continue;
            }

            [$xp] = $this->dom($url);

            foreach ($xp->query('//input[not(@type)] | //input[@type="text"] | //input[@type="number"] | //input[@type="search"] | //input[@type="password"] | //input[@type="email"] | //input[@type="date"] | //input[@type="month"] | //select | //textarea') as $el) {
                /** @var DOMElement $el */
                if ($el->hasAttribute('aria-label') || $el->hasAttribute('aria-labelledby')) {
                    continue;
                }
                $id = $el->getAttribute('id');
                // <label for="id">
                if ($id !== '' && $xp->query('//label[@for="'.$id.'"]')->length > 0) {
                    continue;
                }
                // <label> yang membungkus input
                if ($el->parentNode && strtolower($el->parentNode->nodeName) === 'label') {
                    continue;
                }
                $problem[] = $url.' → '.strtolower($el->nodeName).($id ? '#'.$id : '');
            }
        }

        $this->assertSame([], $problem, "Input tanpa label:\n - ".implode("\n - ", $problem));
    }

    public function test_halaman_migrasi_tidak_pakai_class_warisan(): void
    {
        $warisan = [
            'btn', 'btn-primary', 'btn-secondary', 'btn-sm', 'btn-success', 'btn-danger',
            'btn-warning', 'card', 'card-body', 'card-header', 'card-title',
            'form-control', 'form-group', 'form-label', 'badge', 'badge-success',
            'badge-danger', 'badge-warning', 'badge-secondary', 'alert', 'alert-success',
            'alert-danger', 'modal-overlay', 'modal-content', 'modal-header', 'table-responsive',
        ];
        $problem = [];

        foreach ($this->urls() as $url) {
            if (! $this->sudahMigrasi($url)) {
                continue;
            }

            [$xp] = $this->dom($url);
            foreach ($xp->query('//*[@class]') as $el) {
                foreach (preg_split('/\s+/', trim($el->getAttribute('class'))) as $tok) {
                    if (in_array($tok, $warisan, true)) {
                        $problem[] = $url.' → .'.$tok;
                        break;
                    }
                }
            }
        }

        $this->assertSame([], $problem, "Class warisan di halaman yang sudah dimigrasi:\n - ".implode("\n - ", array_unique($problem)));
    }

    /**
     * Set tab harus punya tepat satu panel yang terlihat.
     *
     * Ini kontrak yangja wurdenpegang resources/js/modules/tabs.js:
     * satu tab ber-aria-selected="true", panelnya TANPA atribut hidden,
     * semua panel lainnya sembunyi. Kalau tidak, klik tab tidak berpindah
     * apa-apa — atau malah menyalakan panel lain dan membiarkan dua isi
     * tampil bersamaan.
     */
    public function test_set_tab_tepat_satu_panel_terlihat(): void
    {
        $problem = [];

        foreach ($this->urls() as $url) {
            [$xp] = $this->dom($url);

            foreach ($xp->query('//*[@role="tablist"]') as $list) {
                /** @var DOMElement $list */
                $ada = static function (DOMElement $el, string $role): array {
                    $found = [];
                    foreach ($el->childNodes as $child) {
                        if ($child instanceof DOMElement && $child->getAttribute('role') === $role) {
                            $found[] = $child;
                        }
                    }

                    return $found;
                };

                $nyala = array_filter($ada($list, 'tab'), fn ($t) => $t->getAttribute('aria-selected') === 'true');
                if (count($nyala) !== 1) {
                    $problem[] = $url.' → tablist dengan '.count($nyala).' tab aktif (harus 1)';
                }

                foreach ($nyala as $tab) {
                    $id = $tab->getAttribute('aria-controls');
                    $panel = $id !== '' ? $xp->query('//*[@id="'.$id.'"]')->item(0) : null;
                    if (! $panel) {
                        $problem[] = $url.' → tab tanpa panel #'.$id;
                        continue;
                    }
                    if ($panel instanceof DOMElement && $panel->hasAttribute('hidden')) {
                        $problem[] = $url.' → tab aktif tapi panel #'.$id.' punya atribut hidden';
                    }
                    if ($panel instanceof DOMElement && $panel->getAttribute('role') !== 'tabpanel') {
                        $problem[] = $url.' → #'.$id.' bukan role=tabpanel';
                    }
                }
            }
        }

        $this->assertSame([], $problem, "Set tab rusak:\n - ".implode("\n - ", array_unique($problem)));
    }

    /** @return list<string> */
/** @return array<int,string> */
    private function urls(): array
    {
        // Id halaman detail diambil dari database, bukan ditulis di sini.
        // Id yang diketik manual akan 404 begitu barisnya terhapus — dan
        // pemeriksa ini akan melaporkan "ada tautan mati" padahal yang rusak
        // hanyalah angka yang sudah usang di tesnya sendiri.
        $pesanan = (int) (\Illuminate\Support\Facades\DB::table('pesanan')->min('id') ?? 0);
        $pembelian = (int) (\Illuminate\Support\Facades\DB::table('pembelian')->min('id') ?? 0);

        $urls = [
            '/dashboard', '/kasir', '/penjualan', '/bahan', '/bahan/mutasi',
            '/produk', '/karyawan', '/absensi', '/penggajian',
            '/kas-shift', '/biaya', '/stok-shift', '/stok-shift/selisih',
            '/laporan', '/pengaturan', '/transfer', '/transfer/create',
            '/kunci-outlet', '/log-aktivitas',
        ];

        if ($pesanan > 0) {
            $urls[] = '/penjualan/'.$pesanan;
        }

        if ($pembelian > 0) {
            $urls[] = '/pembelian/create';
            $urls[] = '/pembelian/'.$pembelian;
        }

        return $urls;
    }

    /**
     * Menghapus halaman dari daftar tungguan setelah dimigrasikan.
     */
    public function test_daftar_tungguan_migrasi_mengecil(): void
    {
        $total = count(self::MENUNGGU_MIGRASI);
        $this->assertLessThanOrEqual(9, $total,
            'Daftar halaman yang menunggu migrasi tumbuh — jangan menambah, tapi migrasikan.');
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}