<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "==========================================================" . PHP_EOL;
echo "               KASIR ALLOWED WEB ROUTES                   " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

$count = 0;
foreach (app('router')->getRoutes() as $route) {
    $name = $route->getName();
    if (!$name || !str_starts_with($name, 'web.')) continue;
    foreach (array_filter($route->methods(), fn($m) => $m !== 'HEAD') as $m) {
        if (\App\Support\Izin::boleh($name, $m, 'kasir')) {
            $count++;
            echo sprintf("%-6s %-32s %s\n", $m, $name, $route->uri());
        }
    }
}
echo "----------------------------------------------------------" . PHP_EOL;
echo "Total routes accessible to Kasir: $count" . PHP_EOL;
