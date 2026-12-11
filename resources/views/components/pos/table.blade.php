@props([
    'id',
    'url',
    /** Kolom: (object)['data','title','mobile','sortable','align','width','class'] */
    'columns' => [],
    /** Peta filter tambahan {paramUrl: selectorCss} — dibaca initServerTable. */
    'filters' => [],
    'order' => null,
    'pageLength' => 25,
    /** Param URL untuk kotak pencarian server (null = tanpa kotak cari). */
    'searchParam' => 'q',
    'searchPlaceholder' => 'Cari di tabel ini…',
])

@php
    $kolom = collect($columns)->map(fn ($c) => (object) (is_string($c) ? ['data' => $c, 'title' => ''] : $c));
    // Kolom pertama yang boleh diurutkan = default order. Collection::search()
// mengembalikan KUNCI kolom (integer) atau false kalau tidak ada yang cocok.
$firstSortable = $kolom->search(fn ($c) => ($c->sortable ?? true));

    $spec = [
        'id' => $id,
        'url' => $url,
        'columns' => $kolom->map(fn ($c) => [
            'data' => $c->data,
            'name' => $c->data,
            'orderable' => $c->sortable ?? true,
            'searchable' => false,
            'className' => trim(
                ($c->class ?? '')
                . ' ' . match ($c->align ?? 'left') {
                    'right' => 'num',
                    'center' => 'center',
                    default => '',
                }
            ),
        ])->values()->all(),
        'filters' => $filters,
        'order' => $order ?? [[$firstSortable === false ? 0 : $firstSortable, 'desc']],
        'pageLength' => $pageLength,
    ];

    // Kotak pencarian divesor dan parameter-nya disatukan DI SINI, supaya satu
    // tabel tidak pernah punya kotak cari yang menulis ke param berbeda dari
    // yang dibaca initServerTable.
    if ($searchParam !== null) {
        $spec['filters'] = array_merge([$searchParam => '#' . $id . '-cari'], $filters);
    }
@endphp

<div class="mb-3 flex flex-wrap items-center gap-2">
    @if($searchParam !== null)
        <div class="pos-filter-search" style="max-width:340px">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="{{ $id }}-cari" class="pos-input" style="padding-left:2.125rem"
                   placeholder="{{ $searchPlaceholder }}" autocomplete="off"
                   aria-label="{{ $searchPlaceholder }}">
        </div>
    @endif

    <button type="button" id="{{ $id }}-reset" class="pos-btn pos-btn-secondary">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset Filter
    </button>

    <span id="{{ $id }}-geser" class="ml-auto text-xs font-semibold text-[var(--fg-subtle)] num"
          aria-live="polite"></span>

    @isset($tools)
        <div class="flex flex-wrap items-center gap-2">{{ $tools }}</div>
    @endisset
</div>

<div class="pos-table-wrap" data-table-body>
    <div class="pos-table-scroll">
        <table id="{{ $id }}" class="pos-table display" style="width:100%">
            <thead>
                <tr>
                    @foreach ($kolom as $c)
                        <th @if(isset($c->mobile)) data-mobile="{{ $c->mobile }}" @endif
                            @if(isset($c->width)) style="width:{{ $c->width }}" @endif
                            scope="col">{{ $c->title ?? '' }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<script type="application/json" data-dt-spec>@json($spec)</script>