<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$router = app('router');
$routes = $router->getRoutes();

$roles = ['owner', 'admin', 'kasir'];
$results = [];

foreach ($routes as $route) {
    $name = $route->getName();
    if (!$name || !str_starts_with($name, 'web.')) continue;
    $methods = array_filter($route->methods(), fn($m) => !in_array($m, ['HEAD']));
    foreach ($methods as $method) {
        $line = ['name' => $name, 'method' => $method, 'uri' => $route->uri()];
        foreach ($roles as $role) {
            $line[$role] = \App\Support\Izin::boleh($name, $method, $role) ? 'ALLOW' : 'DENY';
        }
        $results[] = $line;
    }
}

echo "=== KASIR ALLOWED WEB ROUTES ===" . PHP_EOL;
foreach ($results as $r) {
    if ($r['kasir'] === 'ALLOW') {
        printf("%-8s %-35s %-35s %s\n", $r['method'], $r['name'], $r['uri'], 'kasir:ALLOW admin:' . $r['admin'] . ' owner:' . $r['owner']);
    }
}

echo PHP_EOL . "=== KASIR DENIED WEB ROUTES ===" . PHP_EOL;
foreach ($results as $r) {
    if ($r['kasir'] === 'DENY') {
        printf("%-8s %-35s %-35s %s\n", $r['method'], $r['name'], $r['uri'], 'admin:' . $r['admin'] . ' owner:' . $r['owner']);
    }
}

echo PHP_EOL . "=== SUMMARY ===" . PHP_EOL;
echo "Total web routes: " . count($results) . PHP_EOL;
echo "Kasir allowed:    " . count(array_filter($results, fn($r) => $r['kasir'] === 'ALLOW')) . PHP_EOL;
echo "Kasir denied:     " . count(array_filter($results, fn($r) => $r['kasir'] === 'DENY')) . PHP_EOL;

// Check if any route is denied to owner (owner must have access to everything)
$ownerDenied = array_filter($results, fn($r) => $r['owner'] === 'DENY');
echo "Owner denied:     " . count($ownerDenied) . PHP_EOL;
if (count($ownerDenied) > 0) {
    echo "WARNING: Owner denied on routes:" . PHP_EOL;
    foreach ($ownerDenied as $od) {
        echo "- " . $od['method'] . ' ' . $od['name'] . PHP_EOL;
    }
}

// Check if admin is denied on Pengaturan, Gaji create/update, Log (as per PRD)
$adminDenied = array_filter($results, fn($r) => $r['admin'] === 'DENY');
echo "Admin denied:     " . count($adminDenied) . PHP_EOL;
foreach ($adminDenied as $ad) {
    echo "  (admin denied): " . $ad['method'] . ' ' . $ad['name'] . PHP_EOL;
}
