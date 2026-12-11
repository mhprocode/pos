<?php

/**
 * Audit Menyeluruh untuk Seluruh Blade Views di resources/views
 * 
 * Memeriksa:
 * 1. Kompilasi Blade (Syntax & Parse Error)
 * 2. Validitas seluruh route('...') yang dipanggil di view
 * 3. Validitas komponen Blade <x-...>
 * 4. Pengecekan CSRF pada form POST
 * 5. Deteksi inkonsistensi nama kolom / relasi umum (nama_outlet, nama_karyawan, total_harga, dll.)
 * 6. Pengecekan view yang dipanggil controller vs ketersediaan file view
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

$viewDir = realpath(__DIR__ . '/../resources/views');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewDir));

$bladeFiles = [];
foreach ($files as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
        $bladeFiles[] = $file->getPathname();
    }
}

sort($bladeFiles);

echo "Total file Blade ditemukan: " . count($bladeFiles) . "\n\n";

$issues = [];
$routesUsed = [];
$componentsUsed = [];

// Kumpulkan seluruh route yang terdaftar
$registeredRoutes = [];
foreach (Route::getRoutes() as $r) {
    if ($r->getName()) {
        $registeredRoutes[$r->getName()] = true;
    }
}

foreach ($bladeFiles as $filePath) {
    $relPath = str_replace($viewDir . DIRECTORY_SEPARATOR, '', $filePath);
    $content = file_get_contents($filePath);

    // 1. Uji Kompilasi Blade
    try {
        $compiled = Blade::compileString($content);
    } catch (\Throwable $e) {
        $issues[] = [
            'file' => $relPath,
            'type' => 'COMPILE_ERROR',
            'message' => $e->getMessage()
        ];
    }

    // 2. Ekstrak dan validasi route(...)
    if (preg_match_all('/route\(\s*[\'"]([a-zA-Z0-9\._\-]+)[\'"]/', $content, $matches)) {
        foreach ($matches[1] as $routeName) {
            $routesUsed[$routeName][] = $relPath;
            if (!isset($registeredRoutes[$routeName])) {
                $issues[] = [
                    'file' => $relPath,
                    'type' => 'INVALID_ROUTE',
                    'message' => "Route '{$routeName}' tidak terdaftar di routes/web.php atau routes/api.php"
                ];
            }
        }
    }

    // 3. Ekstrak dan validasi <x-...> components
    if (preg_match_all('/<x-([a-zA-Z0-9\.\-_]+)/', $content, $matches)) {
        foreach ($matches[1] as $componentTag) {
            if ($componentTag === 'slot' || str_starts_with($componentTag, 'slot:')) {
                continue;
            }
            $componentName = str_replace('.', '/', $componentTag);
            $componentsUsed[$componentTag][] = $relPath;
            // Cek apakah view komponen ada di resources/views/components/
            $componentPath = $viewDir . '/components/' . $componentName . '.blade.php';
            if (!file_exists($componentPath)) {
                // Cek apakah ada class component
                $studlyClass = 'App\\View\\Components\\' . str_replace(' ', '', ucwords(str_replace(['.', '-'], ' ', $componentTag)));
                if (!class_exists($studlyClass)) {
                    $issues[] = [
                        'file' => $relPath,
                        'type' => 'MISSING_COMPONENT',
                        'message' => "Komponen '<x-{$componentTag}>' tidak ditemukan (tidak ada {$componentPath} atau {$studlyClass})"
                    ];
                }
            }
        }
    }

    // 4. Cek CSRF pada <form method="POST">
    if (preg_match_all('/<form\b[^>]*\bmethod=[\'"]POST[\'"][^>]*>(.*?)<\/form>/is', $content, $formMatches)) {
        foreach ($formMatches[0] as $formHtml) {
            if (!str_contains($formHtml, '@csrf') && !str_contains($formHtml, 'csrf_field()') && !str_contains($formHtml, 'csrf_token()') && !str_contains($formHtml, '_token')) {
                $issues[] = [
                    'file' => $relPath,
                    'type' => 'MISSING_CSRF',
                    'message' => "Form dengan method POST tanpa directive @csrf"
                ];
            }
        }
    }

    // 5. Cek atribut model yang mungkin salah / tidak konsisten
    $patterns = [
        '/\$([a-zA-Z0-9_]+)->nama_karyawan\b/' => 'Penggunaan nama_karyawan (seharusnya nama)',
        '/\$([a-zA-Z0-9_]+)->nama_kasir\b/' => 'Penggunaan nama_kasir (seharusnya nama / kasir)',
        '/\$([a-zA-Z0-9_]+)->total_harga\b/' => 'Penggunaan total_harga (seharusnya total / subtotal)',
        '/\$([a-zA-Z0-9_]+)->status_bayar\b/' => 'Penggunaan status_bayar (seharusnya status)',
        '/\$([a-zA-Z0-9_]+)->nama_shift\b/' => 'Penggunaan nama_shift (seharusnya nama)',
    ];

    foreach ($patterns as $pattern => $warning) {
        if (preg_match($pattern, $content, $m)) {
            $issues[] = [
                'file' => $relPath,
                'type' => 'SUSPICIOUS_ATTRIBUTE',
                'message' => "{$warning}: '{$m[0]}'"
            ];
        }
    }
}

// 6. Cek seluruh view(...) di Controller
echo "=== PEMERIKSAAN CONTROLLER VIEW CALLS ===\n";
$controllerDir = realpath(__DIR__ . '/../app/Http/Controllers');
$cFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllerDir));
$controllerViewIssues = [];

foreach ($cFiles as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
        $cContent = file_get_contents($f->getPathname());
        if (preg_match_all('/view\(\s*[\'"]([a-zA-Z0-9\._\-]+)[\'"]/', $cContent, $vMatches)) {
            foreach ($vMatches[1] as $vName) {
                if (!View::exists($vName)) {
                    $controllerViewIssues[] = [
                        'controller' => $f->getFilename(),
                        'view' => $vName
                    ];
                }
            }
        }
    }
}

echo "View hilang yang dipanggil Controller: " . count($controllerViewIssues) . "\n";
foreach ($controllerViewIssues as $cIssue) {
    echo "  [ERROR] Controller {$cIssue['controller']} memanggil view '{$cIssue['view']}' tetapi file TIDAK ADA!\n";
}

echo "\n=== HASIL AUDIT BLADE VIEWS ===\n";
echo "Total Isu Ditemukan: " . count($issues) . "\n";

$byType = [];
foreach ($issues as $issue) {
    $byType[$issue['type']][] = $issue;
}

foreach ($byType as $type => $list) {
    echo "\n-- Kategori: {$type} (" . count($list) . ") --\n";
    foreach ($list as $item) {
        echo "  [{$item['file']}] {$item['message']}\n";
    }
}

if (count($issues) === 0 && count($controllerViewIssues) === 0) {
    echo "\n>>> SELURUH BLADE VIEW 100% VALID DAN BERSIH! <<<\n";
}
