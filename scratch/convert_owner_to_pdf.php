<?php

require 'D:/laragon/www/kebab-app/web/vendor/autoload.php';

use Illuminate\Support\Str;

$mdPath = 'D:/laragon/www/kebab-app/web/.docs/panduan-pengguna-owner.md';
$htmlPath = 'D:/laragon/www/kebab-app/web/.docs/panduan-pengguna-owner.html';
$pdfPath = 'D:/laragon/www/kebab-app/web/.docs/panduan-pengguna-owner.pdf';

$mdContent = file_get_contents($mdPath);

// Replace mermaid flowchart with clean HTML executive flow
$mermaidFlowchart = <<<HTML
<div class="sop-flowchart">
    <div class="flow-step"><span class="step-num">1</span> Buka Dashboard & Cek Omset</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">2</span> Pantau Alert Bahan Kritis & Void</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">3</span> Review Laba Kotor vs OPEX</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">4</span> Audit Selisih Stok & Absensi</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">5</span> Buka Periode Payroll & Hitung Otomatis</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">6</span> Finalkan Penggajian & Cetak Slip Gaji</div>
    <div class="flow-arrow">➔</div>
    <div class="flow-step"><span class="step-num">7</span> Analisis Laba Rugi & Strategi Cabang</div>
</div>
HTML;

$mermaidSequence = <<<HTML
<div class="sequence-box">
    <div class="seq-row"><span class="seq-badge">1. Buat Periode</span> Owner menentukan rentang tanggal awal & akhir bulan penggajian.</div>
    <div class="seq-row"><span class="seq-badge">2. Hitung Otomatis</span> Sistem menjalankan <code>sp_hitung_penggajian</code> berbasis kehadiran riil staf.</div>
    <div class="seq-row"><span class="seq-badge">3. Review & Sesuaikan</span> Owner meninjau tunjangan, insentif target omset, atau potongan kasbon.</div>
    <div class="seq-row"><span class="seq-badge">4. Finalkan Gaji</span> Klik "Finalkan Penggajian" (<code>sp_finalkan_penggajian</code>) untuk mengunci periode.</div>
    <div class="seq-row"><span class="seq-badge">5. Cetak Slip</span> Sistem menerbitkan slip gaji individual berformat resmi untuk setiap karyawan.</div>
</div>
HTML;

// Replace both mermaid blocks
$mdContent = preg_replace('/```mermaid\s*flowchart.*?```/s', $mermaidFlowchart, $mdContent);
$mdContent = preg_replace('/```mermaid\s*sequenceDiagram.*?```/s', $mermaidSequence, $mdContent);

// Convert markdown to HTML
$htmlBody = Str::markdown($mdContent);

// Convert images to base64 so HTML is 100% self-contained
$htmlBody = preg_replace_callback('/<img[^>]+src="([^">]+)"/i', function ($matches) {
    $src = $matches[1];
    $fullPath = 'D:/laragon/www/kebab-app/web/.docs/' . ltrim($src, '/');
    if (file_exists($fullPath)) {
        $type = pathinfo($fullPath, PATHINFO_EXTENSION);
        $data = file_get_contents($fullPath);
        $base64 = 'data:image/' . $type . ';base64,' . base64_encode($data);
        return str_replace($src, $base64, $matches[0]);
    }
    return $matches[0];
}, $htmlBody);

$fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Panduan Pengguna: Owner (Pemilik Usaha) · POS Kebab Bang Amir</title>
<style>
    @page {
        size: A4;
        margin: 18mm 16mm;
    }
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        color: #1e293b;
        line-height: 1.6;
        font-size: 10.5pt;
        background: #fff;
        margin: 0;
        padding: 0;
    }
    h1 {
        font-size: 20pt;
        color: #1e1b4b;
        margin-top: 0;
        margin-bottom: 4px;
        padding-bottom: 8px;
        border-bottom: 3px solid #4338ca;
    }
    h2 {
        font-size: 14pt;
        color: #0f172a;
        margin-top: 22pt;
        margin-bottom: 8pt;
        padding-bottom: 4px;
        border-bottom: 1.5px solid #e2e8f0;
        page-break-after: avoid;
    }
    h3 {
        font-size: 12pt;
        color: #3730a3;
        margin-top: 16pt;
        margin-bottom: 6pt;
        page-break-after: avoid;
    }
    h4 {
        font-size: 11pt;
        color: #334155;
        margin-top: 10pt;
        margin-bottom: 4pt;
        page-break-after: avoid;
    }
    p, li {
        color: #334155;
        font-size: 10pt;
    }
    strong {
        color: #0f172a;
    }
    hr {
        border: none;
        border-top: 1px solid #e2e8f0;
        margin: 16pt 0;
    }
    blockquote {
        background: #f5f3ff;
        border-left: 4px solid #6366f1;
        margin: 10pt 0;
        padding: 8pt 14pt;
        border-radius: 0 6pt 6pt 0;
    }
    blockquote p {
        margin: 4pt 0;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin: 12pt 0;
        font-size: 9.5pt;
        page-break-inside: avoid;
    }
    th, td {
        border: 1px solid #cbd5e1;
        padding: 6pt 9pt;
        text-align: left;
    }
    th {
        background: #f1f5f9;
        color: #0f172a;
        font-weight: 600;
    }
    tr:nth-child(even) td {
        background: #f8fafc;
    }
    img {
        max-width: 100%;
        height: auto;
        border-radius: 6pt;
        border: 1px solid #cbd5e1;
        box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        margin: 8pt 0 4pt 0;
        display: block;
        page-break-inside: avoid;
    }
    em {
        color: #64748b;
        font-size: 8.5pt;
        display: block;
        margin-bottom: 12pt;
    }
    .sop-flowchart {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6pt;
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 8pt;
        padding: 10pt;
        margin: 12pt 0;
        page-break-inside: avoid;
    }
    .flow-step {
        background: #fff;
        border: 1px solid #cbd5e1;
        border-radius: 5pt;
        padding: 4pt 8pt;
        font-size: 8.5pt;
        font-weight: 600;
        color: #0f172a;
        box-shadow: 0 1px 2px rgba(0,0,0,0.04);
    }
    .step-num {
        background: #4338ca;
        color: #fff;
        border-radius: 50%;
        display: inline-block;
        width: 15px;
        height: 15px;
        line-height: 15px;
        text-align: center;
        font-size: 7.5pt;
        margin-right: 3pt;
    }
    .flow-arrow {
        color: #94a3b8;
        font-weight: bold;
        font-size: 9pt;
    }
    .sequence-box {
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 8pt;
        padding: 10pt 14pt;
        margin: 12pt 0;
        page-break-inside: avoid;
    }
    .seq-row {
        margin: 6pt 0;
        font-size: 9.5pt;
        color: #334155;
    }
    .seq-badge {
        background: #4338ca;
        color: #fff;
        font-weight: 600;
        font-size: 8pt;
        padding: 2pt 6pt;
        border-radius: 4pt;
        margin-right: 6pt;
        display: inline-block;
    }
    pre {
        background: #0f172a;
        color: #f8fafc;
        padding: 8pt 12pt;
        border-radius: 6pt;
        font-family: Consolas, "Courier New", monospace;
        font-size: 8.5pt;
        line-height: 1.4;
        overflow-x: auto;
        page-break-inside: avoid;
    }
    code {
        font-family: Consolas, "Courier New", monospace;
        background: #f1f5f9;
        color: #b91c1c;
        padding: 1pt 4pt;
        border-radius: 3pt;
        font-size: 9pt;
    }
    pre code {
        background: transparent;
        color: inherit;
        padding: 0;
    }
    ul, ol {
        padding-left: 18pt;
        margin-top: 4pt;
        margin-bottom: 8pt;
    }
    li {
        margin-bottom: 3pt;
    }
</style>
</head>
<body>
{$htmlBody}
</body>
</html>
HTML;

file_put_contents($htmlPath, $fullHtml);
echo "HTML generated successfully: {$htmlPath}\n";

$edgePath = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe';
$cmd = sprintf(
    '"%s" --headless --disable-gpu --print-to-pdf="%s" --no-pdf-header-footer "%s"',
    $edgePath,
    $pdfPath,
    $htmlPath
);

exec($cmd, $out, $ret);
if ($ret === 0 && file_exists($pdfPath)) {
    echo "PDF generated successfully: {$pdfPath} (" . round(filesize($pdfPath) / 1024, 1) . " KB)\n";
} else {
    echo "Failed to generate PDF. Exit code: {$ret}\n";
    print_r($out);
}
