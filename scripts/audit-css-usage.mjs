/**
 * Audit pemakaian class CSS.
 *
 * Tujuannya: menjawab pertanyaan "class mana di pos.css/theme.css yang sudah
 * tidak ada yang memakainya" dengan bukti, bukan tebakan. Script ini sengaja
 * ketat karena pengalaman menunjukkan pemindaian longgar menghasilkan dua jenis
 * kesalahan yang saling meniadakan:
 *
 *   1. Terlalu longgar  -> `pos-btn` terhitung sebagai pemakaian `btn`,
 *      padahal `.btn` memang tidak pernah didefinisikan.
 *   2. Terlalu sempit  -> class yang menempel lewat jalur non-atribut dianggap
 *      mati: kolom DataTables (`'class' => 'nowrap'`), pemetaan `align` di Blade,
 *      prop `size` modal, `is-{{ $tone }}` pada kartu KPI, dan — yang paling
 *      berbahaya — HTML yang disuntik controller PHP lewat mapRow().
 *
 * Jalankan: node scripts/audit-css-usage.mjs
 */
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'

const root = new URL('..', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')
const SOURCE_DIRS = [join(root, 'resources/views'), join(root, 'resources/js'), join(root, 'app')]
const CSS_FILES = [
  join(root, 'resources/css/pos.css'),
  join(root, 'resources/css/theme.css'),
  join(root, 'resources/css/landing.css'),
]
const SOURCE_EXT = /\.(blade\.php|js|php)$/

function walk(dir, out = []) {
  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry)
    if (statSync(full).isDirectory()) walk(full, out)
    else out.push(full)
  }
  return out
}

const sources = SOURCE_DIRS.flatMap((d) => walk(d)).filter((f) => SOURCE_EXT.test(f))
const texts = new Map(sources.map((f) => [f, readFileSync(f, 'utf8')]))

/** Token class yang benar-benar menempel ke DOM. */
const used = new Map() // class -> Set(file)
function mark(token, file) {
  if (!token) return
  if (!used.has(token)) used.set(token, new Set())
  used.get(token).add(file)
}

for (const [file, text] of texts) {
  // 1. Atribut class="..." / class='...' -> token whitespace-exact.
  for (const m of text.matchAll(/class\s*=\s*(?:"([^"]*)"|'([^']*)')/g)) {
    for (const t of (m[1] ?? m[2] ?? '').split(/\s+/)) mark(t, file)
  }

  // 2. Class yang dirakit lewat DOM API.
  for (const m of text.matchAll(/classList\.(?:add|remove|toggle|contains)\(\s*['"`]([^'"`]+)['"`]/g)) {
    for (const t of m[1].split(/\s+/)) mark(t, file)
  }
  for (const m of text.matchAll(/(?:className|class)\s*=\s*['"`]([^'"`]+)['"`]/g)) {
    for (const t of m[1].split(/\s+/)) mark(t, file)
  }

  // 3. Template literal JS yang memuat class="..." di dalamnya.
  for (const m of text.matchAll(/`([^`]*)`/g)) {
    for (const cm of m[1].matchAll(/class="([^"]*)"/g)) {
      for (const t of cm[1].split(/\s+/)) mark(t, file)
    }
  }

  // 4. Konfigurasi kolom DataTables. `['class' => 'nowrap']` di dalam
  //    <script data-dt-spec> tidak terlihat sebagai atribut class=, tapi
  //    benar-benar menempel ke <td> (DataTables 2 masih menerima alias
  //    `class` untuk kolom). Diverifikasi di browser: 23 <td> memakai nowrap.
  for (const m of text.matchAll(/['"]class['"]\s*=>\s*['"]([^'"]*)['"]/g)) {
    for (const t of m[1].split(/\s+/)) mark(t, file)
  }

  // 5. Pemetaan align -> className di x-pos.table:
  //    match($c->align) { 'right' => 'num', 'center' => 'center' }.
  for (const m of text.matchAll(/className['"]?\s*=>[\s\S]{0,900}/g)) {
    if (!m[0].includes('trim(')) continue
    for (const q of m[0].matchAll(/['"]([a-z][a-z-]{1,20})['"]/g)) mark(q[1], file)
  }

  // 6. Nilai atribut yang dirakit menjadi class.
  //    x-pos.modal menulis class="pos-modal {{ $size }}".
  for (const m of text.matchAll(/\bsize="(pos-[a-z0-9-]+)"/g)) mark(m[1], file)

  // 6b. Class yang dirakit dari percabangan di dalamBlade:
  //     class="pos-pos-item pos-pos-item--{{ $habis ? 'habis' : 'ready' }}"
  //     menghasilkan dua nama kelas konkret, dan keduanya harus dihitung
  //     sebagai dipakai — kalau tidak, audit akan salah proposing penghapusan.
  for (const m of text.matchAll(/([a-z][a-z0-9-]*)--\{\{(.*?)\}\}/g)) {
    const prefix = m[1]
    mark(prefix + '--', file)
    for (const v of m[2].matchAll(/'([a-z0-9-]+)'/g)) mark(prefix + '--' + v[1], file)
  }

  // 7. Class yang dirakit DI DALAM PHP. mapRow() pada tiap controller
  //    menyuntik HTML langsung ke JSON DataTables, jadi class-nya tidak pernah
  //    muncul sebagai class="..." di view maupun JS:
  //      'aksi' => '<div class="pos-row-actions">…'
  //      'status' => '<span class="pos-badge pos-badge-dot">…'
  // Ini sumber regresi paling berbahaya — memindai Blade/JS saja membuat
  // pos-badge-dot, pos-badge-neutral, pos-cell-title, dan pos-row-actions
  // terlihat "0 pemakaian" padahal hidup di 9 baris controller.
  for (const m of text.matchAll(/class=(?:\\?["'])([^"'\\]*?(?:pos-[a-z0-9-]+)[^"'\\]*?)(?:\\?["'])/g)) {
    for (const t of m[1].split(/\s+/)) mark(t, file)
  }
}

// 7. Class bernada yang dirakit Blade sebagai `is-{{ $tone }}` di x-pos.kpi.
//    `is-{{` ada di komponen, sedangkan nilai `tone="..."` ada di view pemanggil —
//    keduanya tidak pernah cohabit di satu file, jadi nada dikumpulkan global lalu
//    dicocokkan dengan keberadaan templatenya.
const hasToneTemplate = [...texts.values()].some((t) => t.includes('is-{{'))
if (hasToneTemplate) {
  for (const [file, text] of texts) {
    for (const m of text.matchAll(/\btone="([a-z][a-z-]*)"/g)) mark(`is-${m[1]}`, file)

    // 7b. Nada yang dipilih secara kondisional: :tone="$x >= 0 ? 'netral' : 'negatif'".
    //     Nilainya literal di dalam ekspresi PHP, jadi regex di atas tidak melihatnya
    //     dan is-negatif/is-netral terbaca "0 usage" padahal dipakai. Ini jenis
    //     kesalahan yang paling sering terjadi di komponen: makin pintar sebuah
    //     komponen memilih gaya, makin tidak terlihat oleh pemindai.
    for (const m of text.matchAll(/:tone="([^"]*)"/g)) {
      for (const v of m[1].matchAll(/'([a-z][a-z-]*)'/g)) mark(`is-${v[1]}`, file)
    }
  }
}

/**
 * 7c. Modifier yang datang sebagai prop boolean ke x-pos.money: `tebal`.
 *     Komponen merendernya jadi `is-tebal`, tapi yang menulis prop-nya adalah view
 *     pemanggil — dua berkas berbeda, jadi tidak ada satu pun yang memuat
 *     `is-tebal` sebagai token utuh. Dianggap dipakai bila prop-nya ada.
 */
for (const [file, text] of texts) {
  for (const m of text.matchAll(/<x-pos\.money\b([^>]*)>/g)) {
    if (/\btebal\b/.test(m[1])) mark('is-tebal', file)
  }
}

/**
 * Class yang dibuat pustaka pihak ketiga saat runtime, sehingga tidak pernah
 * muncul di source kita padahal selector-nya wajib hidup:
 *   flatpickr  -> selected / today / inRange / startRange / endRange
 *   TomSelect  -> .item di dalam .ts-control, .focus saat kontrol aktif
 *   DataTables -> .current pada tombol paging yang sedang aktif
 */
// `active` ikut daftar di sini karena .ts-dropdown .active dipakai TomSelect
// untuk menandai opsi yang sedang disorot — kelas itu tidak pernah muncul di
// markup, hanya ditambahkan saat dropdown dibuka.
const VENDOR = /^(flatpickr|ts-|dt-|dataTables_|-?(selected|today|inRange|startRange|endRange|current|item|focus|active|optgroup-header)$)/

/**
 * `.org` dan `.w3` BUKAN class. Keduanya terdeteksi di pos.css hanya karena
 * ekspresi selector ikut memindai URL SVG data-URI
 * (`xmlns='http://www.w3.org/2000/svg'`). Kalau nama serupa muncul di daftar
 * kandidat, itu artefak regex, bukan selector yang bisa dihapus.
 */
const REGEX_ARTEFACT = /^(org|w3)$/

/**
 * Varian yang sengaja belum dipakai view mana pun tapi tetap menyalin API
 * komponen: `x-pos.modal` mendeklarasikan `size` dengan nilai
 * 'pos-modal-lg' | 'pos-modal-xl'. Kalau aturan CSS-nya dihapus, prop
 * `size="pos-modal-xl"` akan tetap dirender tapi tanpa lebar — jadi diam-diam
 * rusak begitu ada yang memakainya. Dipertahankan sampai ada view yang butuh.
 */
const DOCUMENTED_VARIANT = /^(pos-modal-(lg|xl))$/

const defined = new Map()
for (const file of CSS_FILES) {
  const css = readFileSync(file, 'utf8')
    .replace(/\/\*[\s\S]*?\*\//g, '')
    // Baris @import/@source memuat nama berkas ('./theme.css', '*.blade.php')
    // yang kalau ikut dipindai terbaca sebagai nama class. Bukan selector,
    // jadi dibuang sebelum pemindaian.
    .replace(/@(?:import|source)\b[^;]*;/g, '')
  for (const m of css.matchAll(/\.(-?[_a-zA-Z][\w-]*)/g)) {
    if (!defined.has(m[1])) defined.set(m[1], new Set())
    defined.get(m[1]).add(relative(root, file).split('\\').join('/'))
  }
}

const rows = []
for (const [name, files] of defined) {
  const hits = used.get(name)
  rows.push({
    name,
    files: [...files],
    uses: hits ? hits.size : 0,
    where: hits ? [...hits].map((f) => relative(root, f).split('\\').join('/')) : [],
    vendor: VENDOR.test(name),
  })
}

const dead = rows.filter((r) => r.uses === 0 && !r.vendor && !REGEX_ARTEFACT.test(r.name) && !DOCUMENTED_VARIANT.test(r.name))
const vendorRows = rows.filter((r) => r.uses === 0 && r.vendor)
const artefact = rows.filter((r) => REGEX_ARTEFACT.test(r.name))
const variant = rows.filter((r) => r.uses === 0 && DOCUMENTED_VARIANT.test(r.name))
const alive = rows.filter((r) => r.uses > 0)

console.log(`File sumber dipindai        : ${sources.length}`)
console.log(`Class token dipakai         : ${used.size}`)
console.log(`Class didefinisikan di CSS  : ${defined.size}`)
console.log(`  -> hidup (dipakai)        : ${alive.length}`)
console.log(`  -> milik vendor (runtime) : ${vendorRows.length}`)
console.log(`  -> artefak regex          : ${artefact.length}`)
console.log(`  -> varian terdokumentasi  : ${variant.length}`)
console.log(`  -> 0 usage, aman dibuang  : ${dead.length}\n`)

console.log('=== KANDIDAT BUANG ===')
for (const r of dead.sort((a, b) => a.name.localeCompare(b.name))) {
  console.log(`  .${r.name}  (${r.files.join(', ')})`)
}
if (!dead.length) console.log('  (tidak ada — pos.css/theme.css/landing.css sudah bersih)')

console.log('\n=== VARIAN TERNODOKUMENTASI (DIPERTAHANKAN) ===')
console.log('  ' + variant.map((r) => r.name).sort().join(', '))

console.log('\n=== CLASS VENDOR (JANGAN DIBUANG) ===')
console.log('  ' + vendorRows.map((r) => r.name).sort().join(', '))

console.log('\n=== ARTEFAK REGEX (BUKAN SELECTOR) ===')
console.log('  ' + artefact.map((r) => r.name).sort().join(', '))

process.exit(dead.length ? 1 : 0)