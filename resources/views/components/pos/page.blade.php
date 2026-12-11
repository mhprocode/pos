@props([
    'title',
    'subtitle' => null,
    'back' => null,
    // Teks tombol kembali. Tanpa ini tulisannya selalu "Kembali" dan pembaca
    // layar tidak tahu persis ke halaman mana tombol itu melompat.
    'backLabel' => 'Kembali',
    'icon' => null,
])

<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        @if($back)
            <a href="{{ $back }}" class="pos-btn pos-btn-ghost pos-btn-sm mb-1.5 -ml-2">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> {{ $backLabel }}
            </a>
        @endif
        <div class="flex items-center gap-2.5">
            @if($icon)
                <span class="pos-kpi-icon" style="width:36px;height:36px"><i class="{{ $icon }}" aria-hidden="true"></i></span>
            @endif
            <h1 class="text-lg font-extrabold tracking-tight text-[var(--fg)] leading-tight">{{ $title }}</h1>
        </div>
        @if($subtitle)
            <p class="mt-1 text-[13px] text-[var(--fg-subtle)]">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>