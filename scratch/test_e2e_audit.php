<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

// Helper to simulate an HTTP request with an authenticated user
function testRequest($app, $kernel, $user, $method, $uri, $data = [], $headers = []) {
    $session = $app['session']->driver();
    $session->start();
    $data['_token'] = $session->token();

    $request = \Illuminate\Http\Request::create($uri, $method, $data, [], [], array_merge([
        'HTTP_HOST' => '127.0.0.1:8000',
        'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,application/json',
    ], $headers));

    $request->setLaravelSession($session);
    $app->instance('request', $request);

    if ($user) {
        $app['auth']->guard('web')->setUser($user);
        $request->setUserResolver(fn() => $user);
    } else {
        $app['auth']->guard('web')->logout();
        $request->setUserResolver(fn() => null);
    }

    try {
        $response = $kernel->handle($request);
        $status = $response->getStatusCode();
        $location = $response->headers->get('Location');
        $kernel->terminate($request, $response);
        return ['status' => $status, 'location' => $location];
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        return ['status' => $e->getStatusCode(), 'location' => null];
    } catch (\Throwable $e) {
        return ['status' => 500, 'error' => $e->getMessage()];
    }
}

$kasir = \App\Models\Pengguna::where('peran', 'kasir')->first();
$admin = \App\Models\Pengguna::where('peran', 'admin')->first();
$owner = \App\Models\Pengguna::where('peran', 'owner')->first();

echo "Running E2E Access & Isolation Audit...\n";
echo "Kasir user:  {$kasir->username} (outlet_id: {$kasir->outlet_id})\n";
echo "Admin user:  {$admin->username}\n";
echo "Owner user:  {$owner->username}\n\n";

$passCount = 0;
$failCount = 0;

function assertCheck($desc, $condition, &$passCount, &$failCount) {
    if ($condition) {
        echo "  [PASS] $desc\n";
        $passCount++;
    } else {
        echo "  [FAIL] $desc\n";
        $failCount++;
    }
}

// 1. Kasir Allowed Pages
echo "--- 1. Kasir Allowed Pages ---\n";
$res = testRequest($app, $kernel, $kasir, 'GET', '/');
assertCheck("Kasir landing page redirects to /kasir", $res['status'] === 302 && str_ends_with($res['location'], '/kasir'), $passCount, $failCount);

$res = testRequest($app, $kernel, $kasir, 'GET', '/kasir');
assertCheck("Kasir accesses /kasir (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $kasir, 'GET', '/penjualan');
assertCheck("Kasir accesses /penjualan (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $kasir, 'GET', '/stok-shift');
assertCheck("Kasir accesses /stok-shift (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $kasir, 'GET', '/kas-shift');
assertCheck("Kasir accesses /kas-shift (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $kasir, 'GET', '/absensi');
assertCheck("Kasir accesses /absensi (200)", $res['status'] === 200, $passCount, $failCount);

// 2. Kasir Forbidden Managerial Modules (Must be 403)
echo "\n--- 2. Kasir Forbidden Managerial Modules (Expect 403) ---\n";
$forbiddenRoutes = [
    '/dashboard' => 'Dashboard',
    '/produk' => 'Menu & Resep',
    '/bahan' => 'Bahan Baku',
    '/pembelian' => 'Pembelian',
    '/supplier' => 'Supplier',
    '/transfer' => 'Transfer Stok',
    '/promo' => 'Promo',
    '/member' => 'Member',
    '/karyawan' => 'Master Karyawan',
    '/penggajian' => 'Penggajian',
    '/kasbon' => 'Kasbon',
    '/biaya' => 'Biaya Operasional',
    '/laporan' => 'Laporan Eksekutif',
    '/pengaturan' => 'Pengaturan Toko',
    '/log-aktivitas' => 'Log Jejak Audit',
];

foreach ($forbiddenRoutes as $uri => $label) {
    $res = testRequest($app, $kernel, $kasir, 'GET', $uri);
    assertCheck("Kasir cannot access $label ($uri) -> 403", $res['status'] === 403, $passCount, $failCount);
}

// 3. Kasir Forbidden Operations (Void, Edit old sale, etc.)
echo "\n--- 3. Kasir Forbidden Operations (Expect 403) ---\n";
// Find any paid order
$order = \App\Models\Pesanan::where('status', 'dibayar')->first();
if ($order) {
    $res = testRequest($app, $kernel, $kasir, 'POST', "/penjualan/{$order->id}/batalkan", ['alasan' => 'test void']);
    assertCheck("Kasir cannot void order -> 403", $res['status'] === 403, $passCount, $failCount);

    $res = testRequest($app, $kernel, $kasir, 'GET', "/penjualan/{$order->id}/edit");
    assertCheck("Kasir cannot edit order -> 403", $res['status'] === 403, $passCount, $failCount);
}

// 4. Outlet Isolation Security Tests
echo "\n--- 4. Outlet Isolation Security Tests ---\n";
// Find an order from a different outlet
$otherOrder = \App\Models\Pesanan::where('outlet_id', '!=', $kasir->outlet_id)->first();
if ($otherOrder) {
    $res = testRequest($app, $kernel, $kasir, 'GET', "/penjualan/{$otherOrder->id}");
    assertCheck("Kasir cannot view order of another outlet -> 403", $res['status'] === 403, $passCount, $failCount);

    $res = testRequest($app, $kernel, $kasir, 'GET', "/penjualan/{$otherOrder->id}/tiket");
    assertCheck("Kasir cannot print ticket of another outlet -> 403", $res['status'] === 403, $passCount, $failCount);
} else {
    echo "  [INFO] No orders in different outlets to test cross-outlet order view.\n";
}

// Find a stok shift from a different outlet
$otherStokShift = \App\Models\StokShift::where('outlet_id', '!=', $kasir->outlet_id)->first();
if ($otherStokShift) {
    $res = testRequest($app, $kernel, $kasir, 'GET', "/stok-shift/{$otherStokShift->id}");
    assertCheck("Kasir cannot view stok-shift of another outlet -> 403", $res['status'] === 403, $passCount, $failCount);
}

// Attempting to post cross-outlet kas shift
$otherOutlet = \App\Models\Outlet::where('id', '!=', $kasir->outlet_id)->first();
if ($otherOutlet) {
    $otherShift = \App\Models\Shift::where('outlet_id', $otherOutlet->id)->first();
    if ($otherShift) {
        $res = testRequest($app, $kernel, $kasir, 'POST', '/kas-shift', [
            'outlet_id' => $otherOutlet->id,
            'tanggal' => now()->toDateString(),
            'shift_id' => $otherShift->id,
            'modal_awal' => 50000,
        ]);
        $blocked = in_array($res['status'], [403, 423]) || ($res['status'] === 302 && str_contains($res['location'] ?? '', 'kunci-outlet'));
        assertCheck("Kasir cannot open cash shift for another outlet -> Blocked (PIN gate / 403)", $blocked, $passCount, $failCount);
    }
}

// 5. Admin & Owner Role Verification
echo "\n--- 5. Admin & Owner Role Verification ---\n";
$res = testRequest($app, $kernel, $admin, 'GET', '/dashboard');
assertCheck("Admin accesses /dashboard (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $admin, 'GET', '/laporan');
assertCheck("Admin accesses /laporan (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $admin, 'GET', '/produk');
assertCheck("Admin accesses /produk (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $admin, 'GET', '/pengaturan');
assertCheck("Admin denied from /pengaturan -> 403", $res['status'] === 403, $passCount, $failCount);

$res = testRequest($app, $kernel, $admin, 'GET', '/log-aktivitas');
assertCheck("Admin denied from /log-aktivitas -> 403", $res['status'] === 403, $passCount, $failCount);

$res = testRequest($app, $kernel, $owner, 'GET', '/pengaturan');
assertCheck("Owner accesses /pengaturan (200)", $res['status'] === 200, $passCount, $failCount);

$res = testRequest($app, $kernel, $owner, 'GET', '/log-aktivitas');
assertCheck("Owner accesses /log-aktivitas (200)", $res['status'] === 200, $passCount, $failCount);

echo "\n============================================\n";
echo "AUDIT RESULTS: $passCount PASSED, $failCount FAILED\n";
echo "============================================\n";
