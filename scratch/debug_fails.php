<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

$kasir = \App\Models\Pengguna::where('peran', 'kasir')->first();
$order = \App\Models\Pesanan::where('status', 'dibayar')->first();

function test($app, $kernel, $user, $method, $uri, $data = []) {
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    $data['_token'] = $token;

    $request = \Illuminate\Http\Request::create($uri, $method, $data, [], [], [
        'HTTP_HOST' => '127.0.0.1:8000',
        'HTTP_ACCEPT' => 'application/json',
    ]);
    $request->setLaravelSession($session);
    $app->instance('request', $request);
    $app['auth']->guard('web')->setUser($user);
    $request->setUserResolver(fn() => $user);

    $response = $kernel->handle($request);
    echo "URL: $method $uri\n";
    echo "Status: " . $response->getStatusCode() . "\n";
    echo "Body: " . substr($response->getContent(), 0, 300) . "\n";
    echo "Location: " . $response->headers->get('Location') . "\n\n";
}

test($app, $kernel, $kasir, 'POST', "/penjualan/{$order->id}/batalkan", ['alasan' => 'test void']);

$otherOutlet = \App\Models\Outlet::where('id', '!=', $kasir->outlet_id)->first();
$otherShift = \App\Models\Shift::where('outlet_id', $otherOutlet->id)->first();
test($app, $kernel, $kasir, 'POST', '/kas-shift', [
    'outlet_id' => $otherOutlet->id,
    'tanggal' => now()->toDateString(),
    'shift_id' => $otherShift->id,
    'modal_awal' => 50000,
]);
