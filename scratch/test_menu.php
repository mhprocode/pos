<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$kasir = \App\Models\Pengguna::where('peran', 'kasir')->first();
auth()->login($kasir);

$menu = [
    ['group' => 'Kasir', 'items' => [
        ['route' => 'web.pos.index', 'label' => 'Kasir POS', 'icon' => 'fa-solid fa-cash-register', 'hero' => true],
        ['route' => 'web.penjualan.index', 'label' => 'Transaksi', 'icon' => 'fa-solid fa-receipt', 'match' => 'web.penjualan.*'],
    ]],
    ['group' => 'Master Data', 'items' => [
        ['route' => 'web.produk.index', 'label' => 'Menu & Resep', 'icon' => 'fa-solid fa-burger', 'match' => 'web.produk.*'],
        ['route' => 'web.bahan.index', 'label' => 'Bahan & Stok', 'icon' => 'fa-solid fa-boxes-stacked', 'match' => 'web.bahan.*'],
        ['route' => 'web.pembelian.index', 'label' => 'Pembelian', 'icon' => 'fa-solid fa-truck-ramp-box', 'match' => 'web.pembelian.*'],
        ['route' => 'web.supplier.index', 'label' => 'Supplier', 'icon' => 'fa-solid fa-truck-field', 'match' => 'web.supplier.*'],
        ['route' => 'web.promo.index', 'label' => 'Promo', 'icon' => 'fa-solid fa-ticket', 'match' => 'web.promo.*'],
        ['route' => 'web.member.index', 'label' => 'Member', 'icon' => 'fa-solid fa-id-card', 'match' => 'web.member.*'],
        ['route' => 'web.transfer.index', 'label' => 'Transfer Stok', 'icon' => 'fa-solid fa-right-left', 'match' => 'web.transfer.*'],
    ]],
    ['group' => 'Operasional', 'items' => [
        ['route' => 'web.stok-shift.index', 'label' => 'Stok Shift', 'icon' => 'fa-solid fa-clipboard-list', 'match' => 'web.stok-shift.*'],
        ['route' => 'web.kas-shift.index', 'label' => 'Kas Laci Shift', 'icon' => 'fa-solid fa-vault', 'match' => 'web.kas-shift.*'],
        ['route' => 'web.karyawan.absensi', 'label' => 'Absensi', 'icon' => 'fa-solid fa-user-check', 'match' => 'web.karyawan.absensi*'],
    ]],
    ['group' => 'SDM & Keuangan', 'items' => [
        ['route' => 'web.karyawan.index', 'label' => 'Karyawan', 'icon' => 'fa-solid fa-users', 'match' => 'web.karyawan.index'],
        ['route' => 'web.karyawan.penggajian', 'label' => 'Penggajian', 'icon' => 'fa-solid fa-money-check-dollar', 'match' => 'web.karyawan.penggajian*'],
        ['route' => 'web.kasbon.index', 'label' => 'Kasbon', 'icon' => 'fa-solid fa-hand-holding-dollar', 'match' => 'web.kasbon.*'],
        ['route' => 'web.biaya.index', 'label' => 'Biaya Operasional', 'icon' => 'fa-solid fa-receipt', 'match' => 'web.biaya.*'],
        ['route' => 'web.laporan.index', 'label' => 'Laporan', 'icon' => 'fa-solid fa-chart-column', 'match' => 'web.laporan.*'],
    ]],
    ['group' => 'Sistem', 'items' => [
        ['route' => 'web.pengaturan.index', 'label' => 'Pengaturan', 'icon' => 'fa-solid fa-gear', 'match' => 'web.pengaturan.*'],
        ['route' => 'web.log.index', 'label' => 'Jejak Audit', 'icon' => 'fa-solid fa-clipboard-list', 'match' => 'web.log.*'],
    ]],
];

echo "=== RAW EVALUATION OF \$kasir->bolehLihat() ===" . PHP_EOL;
foreach ($menu as $sec) {
    foreach ($sec['items'] as $item) {
        $usingMatch = $kasir->bolehLihat($item['match'] ?? $item['route']);
        $usingRoute = $kasir->bolehLihat($item['route']);
        echo sprintf("%-25s | route: %-25s | with match: %s | with route: %s\n",
            $item['label'],
            $item['route'],
            $usingMatch ? 'SHOW' : 'HIDE',
            $usingRoute ? 'SHOW' : 'HIDE'
        );
    }
}
