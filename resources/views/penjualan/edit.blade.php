@extends('layouts.admin')

@section('title', 'Edit Draf ' . $pesanan->no_struk)
@section('page_title', 'Edit Draf ' . $pesanan->no_struk)

@section('content')

<x-pos.page
    title="Edit Draf {{ $pesanan->no_struk }}"
    subtitle="Draf belum memotong stok/uang — aman diubah. Setelah simpan, bayar dari kasir atau halaman struk."
    icon="fa-solid fa-pen"
    back="{{ route('web.penjualan.show', $pesanan->id) }}"
    back-label="Kembali ke Struk">
    <x-slot:actions>
        <span class="pos-badge pos-badge-caution pos-badge-lg">DRAF</span>
    </x-slot:actions>
</x-pos.page>

<div class="pos-pos-grid">
    <section aria-labelledby="edit-katalog-judul">
        <h2 id="edit-katalog-judul" class="sr-only">Katalog menu</h2>
        <div class="pos-pos-bar">
            <div class="ml-auto">
                <label class="pos-label" for="posSearchInput">Cari menu</label>
                <div class="pos-filter-search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="posSearchInput" class="pos-input"
                           placeholder="Cari menu…" autocomplete="off" oninput="filterSearch(this.value)">
                </div>
            </div>
        </div>
        <div class="pos-pos-kategori" role="group" aria-label="Saring menu">
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm pos-filter-kat"
                    aria-pressed="true" onclick="filterKategori('all', this)">Semua Menu</button>
            @foreach($kategoriList as $kat)
                <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm pos-filter-kat"
                        aria-pressed="false" onclick="filterKategori('kat-{{ $kat->id }}', this)">
                    {{ $kat->nama }}
                </button>
            @endforeach
        </div>
        <div id="posProductGrid" class="pos-pos-grid-menu">
            @forelse($produkList as $p)
                @php
                    $stokInfo = $stokProduk->get($p->id_produk);
                    $sisaPorsi = $stokInfo ? (int) $stokInfo->sisa_porsi : 0;
                    $hargaJual = $stokInfo ? (float) $stokInfo->harga_jual : (float) $p->harga_jual;
                    $hargaOnline = $stokInfo ? (float) ($stokInfo->harga_online ?: $hargaJual) : (float) ($p->harga_online ?: $hargaJual);
                    $isHabis = ($p->jenis === 'racikan' && $sisaPorsi <= 0);
                @endphp
                <div class="pos-pos-item pos-pos-item--{{ $isHabis ? 'habis' : 'ready' }} kat-{{ $p->kategori_id }}"
                     data-nama="{{ $p->nama }}" role="button" tabindex="0"
                     aria-label="Tambah {{ $p->nama }} ke keranjang"
                     onclick="addToCart({{ $p->id_produk }}, '{{ addslashes($p->nama) }}', {{ $hargaJual }}, {{ $hargaOnline }})"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
                    <div class="flex items-start justify-between gap-2">
                        <span class="pos-badge pos-badge-primary">{{ $p->kategori->nama ?? 'Menu' }}</span>
                        @if($isHabis)<span class="pos-badge pos-badge-negative">HABIS</span>@endif
                    </div>
                    <p class="mt-1.5 text-[0.9rem] font-bold leading-tight text-[var(--fg)]">{{ $p->nama }}</p>
                    <div class="mt-2 flex items-end justify-between gap-2">
                        <div>
                            <p class="text-[0.65rem] uppercase tracking-wide text-[var(--fg-subtle)]">Harga</p>
                            <p class="text-[1rem] font-extrabold text-[var(--primary)] num">{{ \App\Support\Angka::rupiah($hargaJual) }}</p>
                        </div>
                        <button type="button" class="pos-btn pos-btn-primary pos-btn-icon pos-btn-sm"
                                aria-label="Tambah {{ $p->nama }}"
                                onclick="event.stopPropagation(); addToCart({{ $p->id_produk }}, '{{ addslashes($p->nama) }}', {{ $hargaJual }}, {{ $hargaOnline }})">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-10 text-center">
                    <div class="pos-empty-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></div>
                    <p class="pos-empty-title">Belum ada menu aktif</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="pos-pos-cart" aria-labelledby="edit-keranjang-judul">
        <div class="pos-card">
            <div class="pos-card-head">
                <h2 id="edit-keranjang-judul" class="pos-card-title">Isi Draf</h2>
                <button type="button" class="pos-btn pos-btn-ghost pos-btn-icon pos-btn-sm"
                        onclick="clearCart()" aria-label="Kosongkan keranjang">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                </button>
            </div>
            <div class="pos-card-body">
                <form id="posCheckoutForm" onsubmit="submitEditDraft(event)">
                    @csrf
                    @method('PUT')
                    <fieldset class="mb-3">
                        <legend class="pos-label">Jenis Pesanan</legend>
                        <div class="grid grid-cols-3 gap-1.5">
                            @foreach(['makan_di_tempat' => 'Dine-in', 'bungkus' => 'Bungkus', 'online' => 'Online'] as $val => $lbl)
                                <label class="pos-btn pos-btn-secondary pos-btn-sm justify-center" id="btnType{{ ucfirst(explode('_', $val)[0]) }}">
                                    <input type="radio" name="jenis_pesanan" value="{{ $val }}" class="sr-only"
                                           @checked($pesanan->jenis_pesanan === $val) onchange="updateOrderType('{{ $val }}')">
                                    {{ $lbl }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div id="posOnlineFields" class="mb-2 grid grid-cols-1 gap-2 sm:grid-cols-2" @if($pesanan->jenis_pesanan !== 'online') hidden @endif>
                        <div>
                            <label class="pos-label" for="posPlatformOnline">Platform Online</label>
                            <select id="posPlatformOnline" class="pos-select">
                                <option value="">— Pilih platform —</option>
                                @foreach(['GoFood','GrabFood','ShopeeFood','Lainnya'] as $pl)
                                    <option value="{{ $pl }}" @selected($pesanan->platform_online === $pl)>{{ $pl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="pos-label" for="posPotonganPlatform">Komisi Platform (Rp)</label>
                            <input type="number" id="posPotonganPlatform" class="pos-input num" min="0"
                                   value="{{ (float) ($pesanan->potongan_platform ?? 0) }}" inputmode="numeric">
                        </div>
                    </div>
                    <div class="mb-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <div>
                            <label class="pos-label" for="posPromoKodeEdit">Kode Promo</label>
                            <input type="text" id="posPromoKodeEdit" class="pos-input" maxlength="30"
                                   value="{{ $pesanan->promo_kode }}" autocomplete="off" style="text-transform:uppercase">
                        </div>
                        <div>
                            <label class="pos-label" for="posNamaPelanggan">Nama Pelanggan</label>
                            <input type="text" id="posNamaPelanggan" class="pos-input" maxlength="100"
                                   value="{{ $pesanan->nama_pelanggan }}" autocomplete="off">
                        </div>
                        <div>
                            <label class="pos-label" for="posTeleponPelanggan">No. HP</label>
                            <input type="tel" id="posTeleponPelanggan" class="pos-input num" maxlength="20"
                                   value="{{ $pesanan->no_telepon_pelanggan }}" autocomplete="off" inputmode="tel">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="pos-label" for="posCatatanPesanan">Catatan Struk</label>
                            <input type="text" id="posCatatanPesanan" class="pos-input" maxlength="255"
                                   value="{{ $pesanan->catatan }}" autocomplete="off">
                        </div>
                    </div>
                    <div id="posCartItemsList" class="pos-pos-cart-list" aria-live="polite"></div>
                    <div class="pos-pos-total mt-3">
                        <div class="flex items-center justify-between text-[0.82rem] text-[var(--fg-muted)]">
                            <span>Subtotal</span><span id="labelPosSubtotal" class="num">Rp 0</span>
                        </div>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <label class="text-[0.82rem] text-[var(--fg-muted)]" for="posDiskonInput">Diskon (Rp)</label>
                            <input type="number" id="posDiskonInput" value="{{ (float) $pesanan->diskon }}" min="0"
                                   class="pos-input num !w-24 !py-1 text-right" oninput="recalcTotals()">
                        </div>
                        <p id="posDiskonInfo" class="mt-1 text-[0.72rem] font-semibold"
                           data-batas="{{ $diskonMaks }}" data-ambang="{{ $diskonAmbang }}">
                            Batas {{ $diskonMaks }}% · alasan wajib mulai {{ $diskonAmbang }}%
                        </p>
                        <div id="posDiskonAlasanWrap" class="mt-1.5 @if(!((float) $pesanan->diskon > 0)) hidden @endif">
                            <label class="pos-label text-[0.75rem]" for="posDiskonAlasan">Alasan diskon</label>
                            <input type="text" id="posDiskonAlasan" class="pos-input !py-1" value="{{ $pesanan->diskon_alasan }}">
                        </div>
                        <div class="mt-2 flex items-baseline justify-between border-t border-[var(--pos-border-subtle)] pt-2">
                            <span class="text-[0.95rem] font-extrabold">Total Bayar</span>
                            <span id="labelPosTotal" class="text-[1.35rem] font-extrabold text-[var(--positive-700)] num">Rp 0</span>
                        </div>
                    </div>
                    <button type="submit" id="btnPosBayar" class="pos-btn pos-btn-primary mt-3 w-full">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Perubahan Draf
                    </button>
                </form>
            </div>
        </div>
    </section>
</div>

<script>
    let cart = @json($cartAwal ?? []);
    let currentOrderType = @json($pesanan->jenis_pesanan);

    function rupiah(n) {
        if (window.formatRupiah) return window.formatRupiah(n);
        return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    }
    function escapeHtml(str) {
        if (window.escapeHtml) return window.escapeHtml(str);
        if (!str) return '';
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    }
    function hargaItem(item) {
        return (currentOrderType === 'online' && item.harga_online) ? item.harga_online : item.harga_jual;
    }
    function updateOrderType(type) {
        currentOrderType = type;
        document.getElementById('posOnlineFields').hidden = type !== 'online';
        renderCart();
    }
    function filterKategori(katClass, btn) {
        document.querySelectorAll('.pos-filter-kat').forEach(b => {
            const aktif = b === btn;
            b.classList.toggle('pos-btn-primary', aktif);
            b.classList.toggle('pos-btn-secondary', !aktif);
        });
        document.querySelectorAll('#posProductGrid > *').forEach(card => {
            card.style.display = (katClass === 'all' || card.classList.contains(katClass)) ? '' : 'none';
        });
    }
    function filterSearch(keyword) {
        const q = keyword.toLowerCase().trim();
        document.querySelectorAll('#posProductGrid > *').forEach(card => {
            if (!card.dataset.nama) return;
            card.style.display = card.dataset.nama.toLowerCase().includes(q) ? '' : 'none';
        });
    }
    function addToCart(produkId, nama, hargaJual, hargaOnline) {
        const ex = cart.find(i => i.produk_id === produkId && (i.opsi_ids||[]).length === 0);
        if (ex) ex.jumlah += 1;
        else cart.push({produk_id: produkId, nama, harga_jual: hargaJual, harga_online: hargaOnline, jumlah: 1, catatan: '', opsi_ids: [], tanpa_bahan_ids: []});
        renderCart();
    }
    function changeQty(idx, d) {
        if (!cart[idx]) return;
        cart[idx].jumlah += d;
        if (cart[idx].jumlah <= 0) cart.splice(idx, 1);
        renderCart();
    }
    function removeItem(idx) { cart.splice(idx, 1); renderCart(); }
    function clearCart() { cart = []; renderCart(); }
    function renderCart() {
        const el = document.getElementById('posCartItemsList');
        if (cart.length === 0) {
            el.innerHTML = '<div class="py-8 text-center"><p class="pos-empty-title">Keranjang kosong</p></div>';
        } else {
            el.innerHTML = cart.map((item, idx) => {
                const harga = hargaItem(item);
                return `<div class="pos-pos-cart-item flex-col items-start gap-1">
                    <div class="flex items-center justify-between w-full">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[0.85rem] font-bold">${escapeHtml(item.nama)}</p>
                            <p class="text-[0.72rem] text-[var(--fg-subtle)]">${rupiah(harga)} &times; ${item.jumlah}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-icon pos-btn-sm" onclick="changeQty(${idx},-1)">−</button>
                            <span class="num w-5 text-center font-bold">${item.jumlah}</span>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-icon pos-btn-sm" onclick="changeQty(${idx},1)">+</button>
                            <button type="button" class="pos-btn pos-btn-danger pos-btn-icon pos-btn-sm ml-1" onclick="removeItem(${idx})"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </div></div>`;
            }).join('');
        }
        recalcTotals();
    }
    function recalcTotals() {
        const subtotal = cart.reduce((t, i) => t + hargaItem(i) * i.jumlah, 0);
        const diskon = parseFloat(document.getElementById('posDiskonInput').value) || 0;
        document.getElementById('labelPosSubtotal').textContent = rupiah(subtotal);
        document.getElementById('labelPosTotal').textContent = rupiah(Math.max(0, subtotal - diskon));
        document.getElementById('btnPosBayar').disabled = cart.length === 0;
    }
    async function submitEditDraft(e) {
        e.preventDefault();
        if (cart.length === 0) return;
        const btn = document.getElementById('btnPosBayar');
        btn.disabled = true;
        const jenis = document.querySelector('input[name="jenis_pesanan"]:checked')?.value || currentOrderType;
        const payload = {
            jenis_pesanan: jenis,
            platform_online: (document.getElementById('posPlatformOnline')?.value || '').trim() || null,
            potongan_platform: parseFloat(document.getElementById('posPotonganPlatform')?.value) || 0,
            member_id: @json($pesanan->member_id),
            promo_kode: (document.getElementById('posPromoKodeEdit')?.value || '').trim().toUpperCase() || null,
            nama_pelanggan: document.getElementById('posNamaPelanggan').value,
            no_telepon_pelanggan: document.getElementById('posTeleponPelanggan').value || null,
            catatan: document.getElementById('posCatatanPesanan').value,
            diskon: parseFloat(document.getElementById('posDiskonInput').value) || 0,
            diskon_alasan: (document.getElementById('posDiskonAlasan')?.value || '').trim() || null,
            items: cart.map(i => ({produk_id: i.produk_id, jumlah: i.jumlah, catatan: i.catatan, opsi_ids: i.opsi_ids || [], tanpa_bahan_ids: i.tanpa_bahan_ids || []})),
        };
        try {
            const res = await fetch("{{ route('web.penjualan.update', $pesanan->id) }}", {
                method: 'PUT',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value},
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && (data.sukses || data.pesanan_id)) {
                window.location.href = data.redirect || "{{ route('web.penjualan.show', $pesanan->id) }}";
            } else {
                if (window.UI?.toast?.error) window.UI.toast.error('Gagal menyimpan', data.pesan || data.message || 'Terjadi kesalahan.');
                btn.disabled = false;
            }
        } catch (err) {
            if (window.UI?.toast?.error) window.UI.toast.error('Koneksi terputus', err.message);
            btn.disabled = false;
        }
    }
    renderCart();
</script>

@endsection
