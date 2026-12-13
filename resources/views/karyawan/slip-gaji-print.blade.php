<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip Gaji - {{ $detail->karyawan->nama ?? 'Karyawan' }} - {{ $penggajian->periode_mulai->format('M Y') }}</title>
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('brand/favicon-64.png') }}">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            margin: 0;
            padding: 24px 16px;
            font-size: 14px;
            line-height: 1.5;
        }
        .slip-box {
            max-width: 680px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 36px 32px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }
        .header h1 {
            margin: 0;
            font-size: 1.6rem;
            font-weight: 800;
            color: #ea580c;
            letter-spacing: 0.5px;
        }
        .header p {
            margin: 4px 0 0;
            font-size: 0.85rem;
            color: #475569;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 24px;
            font-size: 0.85rem;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            border-bottom: 1px solid #f1f5f9;
        }
        .meta-label {
            color: #64748b;
        }
        .meta-value {
            font-weight: 600;
            color: #0f172a;
        }
        .slip-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
            font-size: 0.85rem;
        }
        .slip-table th, .slip-table td {
            padding: 9px 12px;
        }
        .slip-table th {
            background: #f8fafc;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            text-align: left;
            color: #334155;
            font-weight: 700;
        }
        .total-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
        }
        .total-label {
            font-weight: 700;
            font-size: 0.95rem;
            color: #334155;
        }
        .total-value {
            font-weight: 800;
            font-size: 1.4rem;
            color: #059669;
        }
        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            text-align: center;
            margin-top: 40px;
            font-size: 0.85rem;
        }
        .sign-line {
            margin-top: 56px;
            border-top: 1px solid #64748b;
            display: inline-block;
            width: 180px;
        }
        .no-print {
            text-align: center;
            margin-bottom: 20px;
            display: flex;
            justify-content: center;
            gap: 10px;
        }
        .print-action-btn {
            background: #ea580c;
            color: #ffffff;
            padding: 9px 20px;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: background 0.15s;
        }
        .print-action-btn:hover {
            background: #c2410c;
        }
        .print-close-btn {
            background: #475569;
        }
        .print-close-btn:hover {
            background: #334155;
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; padding: 0 !important; }
            .slip-box { border: none !important; box-shadow: none !important; padding: 0 !important; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button type="button" class="print-action-btn" onclick="window.print()">Cetak Slip Gaji</button>
    <button type="button" class="print-action-btn print-close-btn" onclick="window.close()">Tutup Jendela</button>
</div>

<div class="slip-box">
    <div class="header">
        <h1>BANG AMIR KEBAB</h1>
        <p>{{ $detail->outlet->nama ?? $detail->outlet->nama_outlet ?? 'Outlet Bang Amir' }} &bull; {{ $detail->outlet->alamat ?? '' }}</p>
        <p style="font-weight: bold; margin-top: 8px; color: #0f172a;">SLIP GAJI KARYAWAN</p>
    </div>

    <div class="meta-grid">
        <div>
            <div class="meta-row">
                <span class="meta-label">NIP:</span>
                <span class="meta-value">{{ $detail->karyawan->nip ?? '-' }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Nama Karyawan:</span>
                <span class="meta-value">{{ $detail->karyawan->nama ?? '-' }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Jabatan:</span>
                <span class="meta-value">{{ $detail->karyawan->jabatan ?? '-' }}</span>
            </div>
        </div>
        <div>
            <div class="meta-row">
                <span class="meta-label">Periode Gaji:</span>
                <span class="meta-value">{{ $penggajian->periode_mulai->format('d/m/Y') }} &ndash; {{ $penggajian->periode_selesai->format('d/m/Y') }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Hari Hadir:</span>
                <span class="meta-value">{{ $detail->hari_hadir }} hari</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Menit Telat:</span>
                <span class="meta-value">{{ $detail->menit_telat }} menit</span>
            </div>
        </div>
    </div>

    <table class="slip-table">
        <thead>
            <tr>
                <th>Komponen Pendapatan</th>
                <th style="text-align: right;">Jumlah (Rp)</th>
                <th>Komponen Potongan</th>
                <th style="text-align: right;">Jumlah (Rp)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Gaji Pokok</td>
                <td style="text-align: right;">{{ \App\Support\Angka::angka($detail->gaji_pokok) }}</td>
                <td>Potongan Telat</td>
                <td style="text-align: right; color: #dc2626;">{{ \App\Support\Angka::angka($detail->potongan_telat) }}</td>
            </tr>
            <tr>
                <td>Lembur</td>
                <td style="text-align: right;">{{ \App\Support\Angka::angka($detail->lembur) }}</td>
                <td>Potongan Alpha</td>
                <td style="text-align: right; color: #dc2626;">{{ \App\Support\Angka::angka($detail->potongan_alpha) }}</td>
            </tr>
            <tr>
                <td>Bonus Omset</td>
                <td style="text-align: right;">{{ \App\Support\Angka::angka($detail->bonus_omset) }}</td>
                <td>Potongan Lain / Kasbon</td>
                <td style="text-align: right; color: #dc2626;">{{ \App\Support\Angka::angka($detail->potongan_lain) }}</td>
            </tr>
            <tr>
                <td>Bonus Manual / Kinerja</td>
                <td style="text-align: right;">{{ \App\Support\Angka::angka($detail->bonus_manual) }}</td>
                <td></td>
                <td></td>
            </tr>
            <tr>
                <td>Tunjangan Tambahan</td>
                <td style="text-align: right;">{{ \App\Support\Angka::angka($detail->tunjangan) }}</td>
                <td></td>
                <td></td>
            </tr>
            @php
                $totPendapatan = $detail->gaji_pokok + $detail->lembur + $detail->bonus_omset + $detail->bonus_manual + $detail->tunjangan;
                $totPotongan = $detail->potongan_telat + $detail->potongan_alpha + $detail->potongan_lain;
            @endphp
            <tr style="font-weight: bold; border-top: 1px solid #cbd5e1; background: #fafafa;">
                <td>Total Pendapatan</td>
                <td style="text-align: right; color: #16a34a;">Rp {{ \App\Support\Angka::angka($totPendapatan) }}</td>
                <td>Total Potongan</td>
                <td style="text-align: right; color: #dc2626;">Rp {{ \App\Support\Angka::angka($totPotongan) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="total-box">
        <span class="total-label">GAJI BERSIH DITERIMA (TAKE HOME PAY):</span>
        <span class="total-value">Rp {{ \App\Support\Angka::angka($detail->gaji_bersih) }}</span>
    </div>

    @if($detail->catatan)
        <div style="font-size: 0.8rem; color: #64748b; margin-bottom: 20px;">
            <em>Catatan: {{ $detail->catatan }}</em>
        </div>
    @endif

    <div class="signatures">
        <div>
            <div>Penerima,</div>
            <div class="sign-line"></div>
            <div style="margin-top: 6px; font-weight: 600;">{{ $detail->karyawan?->nama ?? 'Karyawan' }}</div>
        </div>
        <div>
            <div>Manajemen Outlet / Pengelola,</div>
            <div class="sign-line"></div>
            <div style="margin-top: 6px; font-weight: 600;">Bang Amir Kebab</div>
        </div>
    </div>
</div>

</body>
</html>
