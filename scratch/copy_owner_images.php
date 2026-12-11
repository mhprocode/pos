<?php

$brain = 'C:/Users/luthf/.gemini/antigravity-ide/brain/02eae6a4-6f50-45fb-b22b-d3dbfbac9eeb';
$dest = 'd:/laragon/www/kebab-app/web/.docs/images/owner';

if (!is_dir($dest)) {
    mkdir($dest, 0777, true);
}

$map = [
    '01_dashboard_owner' => '01_dashboard_eksekutif.png',
    '02_laporan_laba_rugi' => '02_laporan_laba_rugi.png',
    '03_penggajian_index' => '03_penggajian_karyawan.png',
    '05_pengaturan_outlet' => '04_pengaturan_outlet.png',
    '06_pengaturan_pin_dan_shift' => '05_pengaturan_pin_shift.png',
    '07_pengaturan_pengguna' => '06_pengaturan_pengguna.png',
    '08_log_aktivitas' => '07_log_aktivitas_audit.png',
    '09_kunci_outlet_owner' => '08_kunci_outlet.png',
];

$files = scandir($brain);
foreach ($map as $prefix => $target) {
    $found = false;
    foreach ($files as $f) {
        if (str_starts_with($f, $prefix) && str_ends_with($f, '.png')) {
            copy("$brain/$f", "$dest/$target");
            echo "Copied $f -> $target (" . filesize("$dest/$target") . " bytes)\n";
            $found = true;
            break;
        }
    }
    if (!$found) {
        echo "NOT FOUND: $prefix\n";
    }
}
