@extends('layouts.admin')

@section('title', 'Buka Kunci Outlet')
@section('page_title', 'Buka Kunci Outlet')

@section('content')

<div class="max-w-[34rem] mx-auto">

    <x-pos.page
        title="Buka Kunci Outlet"
        subtitle="Pilih outlet yang sedang kamu kerjakan, lalu masukkan PIN outlet tersebut. Kunci berlaku {{ $masaMenit }} menit — setelah itu diminta lagi."
        icon="fa-solid fa-lock-open" />

    @if($aktif)
        <div class="pos-card mb-3 border-l-4 border-l-[var(--positive-600)]">
            <div class="pos-card-body flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[0.78rem] font-bold uppercase tracking-wide text-[var(--fg-subtle)]">
                        Sedang terbuka
                    </div>
                    <div class="text-base font-extrabold text-[var(--fg)]">{{ $aktif->nama }}</div>
                    <div class="text-xs text-[var(--fg-subtle)]">
                        Sisa <span id="sisaKunci" class="font-bold text-[var(--positive-700)]" data-detik="{{ $sisaDetik }}">{{ gmdate('i:s', $sisaDetik) }}</span>
                        dari masa berlaku
                    </div>
                </div>
                <form method="POST" action="{{ route('web.kunci.tutup') }}" class="m-0">
                    @csrf
                    <button type="submit" class="pos-btn pos-btn-secondary">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i> Kunci Sekarang
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if($sudahAdaPin === 0)
        <div class="pos-card mb-3 border-l-4 border-l-[var(--caution-600)]">
            <div class="pos-card-body text-sm">
                <strong class="block text-[var(--fg)]">Belum ada outlet yang punya PIN</strong>
                <span class="text-[var(--fg-subtle)]">
                    Masuk ke <strong>Pengaturan &rarr; Outlet</strong> sebagai owner untuk menetapkan PIN
                    setiap outlet. Tanpa PIN, tidak ada data yang bisa diisi — itu memang tujuannya.
                </span>
            </div>
        </div>
    @endif

    <div class="pos-card">
        <div class="pos-card-head">
            <h2 class="pos-card-title">Masukkan PIN</h2>
            <i class="fa-solid fa-keyboard text-[var(--primary)]" aria-hidden="true"></i>
        </div>

        <form method="POST" action="{{ route('web.kunci.buka') }}">
            @csrf
            <input type="hidden" name="redirect" value="{{ $redirect }}">

            <div class="pos-card-body">
                <div class="pos-field">
                    <label class="pos-label" for="kunci-outlet">Outlet</label>
                    <select id="kunci-outlet" name="outlet_id" class="pos-input" required>
                        <option value="">-- Pilih outlet --</option>
                        @foreach($outlets as $o)
                            <option value="{{ $o->id }}" @selected($dipilih === (int) $o->id)>
                                {{ $o->nama }}@if($o->pin_outlet === null || $o->pin_outlet === '') (belum ada PIN) @endif
                            </option>
                        @endforeach
                    </select>
                    <span class="pos-hint">Outlet dengan PIN akan terbuka setelah PIN benar.</span>
                </div>

                <div class="pos-field mt-3">
                    <label class="pos-label" for="kunci-pin">PIN Outlet</label>
                    <input type="password" id="kunci-pin" name="pin" class="pos-input num text-center tracking-[0.4em] text-xl py-2.5"
                           inputmode="numeric" autocomplete="off" maxlength="32" required
                           @if($dipilih > 0) autofocus @endif
                           placeholder="••••">
                    <span class="pos-hint">PIN ditentukan owner untuk outlet ini. Beda dengan password akunmu.</span>
                </div>
            </div>

            <div class="pos-card-foot justify-end">
                <button type="submit" class="pos-btn pos-btn-primary">
                    <i class="fa-solid fa-lock-open" aria-hidden="true"></i> Buka Kunci
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // Hitung mundur sisa masa berlaku supaya kasir tahu kapan akan diminta
    // lagi, bukan penolakan yang tiba-tiba di tengah transaksi.
    (function () {
        const el = document.getElementById('sisaKunci');
        if (!el) return;

        let sisa = parseInt(el.dataset.detik, 10) || 0;
        setInterval(() => {
            if (sisa <= 0) {
                el.textContent = '00:00';
                return;
            }
            sisa -= 1;
            const m = Math.floor(sisa / 60);
            const s = sisa % 60;
            el.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        }, 1000);
    })();
</script>

@endsection
