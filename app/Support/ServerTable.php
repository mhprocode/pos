<?php

namespace App\Support;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Server-side DataTables: mendorong paginasi, pencarian, dan pengurutan ke
 * MySQL. Halaman POS bisa ratusan ribu baris, jadi `->paginate()` (memuat
 * semua baris ke memori baru dipotong di PHP) terlalu berat.
 *
 * Dua aturan yang tidak bisa ditawar:
 *
 *  1. Nama kolom untuk `order` dan `search` selalu lewat daftar putih dari
 *     controller — `columns[3][name]` datang dari peramban.
 *  2. `recordsTotal` dihitung tanpa filter, `recordsFiltered` dengan filter.
 *     Kalau dicampur, footer dan lencana filter jadi berbeda kebenaran.
 */
final class ServerTable
{
    /** Batas atas defensif: peramban bisa mengirim length=100000. */
    private const MAX_LENGTH = 200;

    /**
     * @param  array<int,string>  $searchColumns  Ekspresi SQL yang boleh dicari.
     * @param  array<string,string>  $orderColumns  [index kolom DT => ekspresi SQL].
     * @param  array<string,callable>  $counters  Angka untuk kartu KPI, dihitung
     *                                          dengan filter yang SAMA seperti tabel.
     * @param  callable  $mapRow  fn(object $row): array<string,mixed>
     * @param  callable|null  $countersResolver  fn(Builder $filtered, string $term): array
     * @return array{data: array, recordsTotal: int, recordsFiltered: int, counters: array}
     */
    public static function query(
        Request $request,
        QueryBuilder $query,
        array $searchColumns,
        array $orderColumns,
        ?callable $mapRow = null,
        array $counters = [],
        ?callable $countersResolver = null,
        ?string $keyColumn = null,
    ): array {
        $total = (clone $query)->getCountForPagination();

        $term = self::searchTerm($request);
        if ($term !== '' && $searchColumns !== []) {
            self::applySearch($query, $term, $searchColumns);
        }

        $filtered = (clone $query)->getCountForPagination();

        // Disalin sebelum paginasi dipasang: kalau counters menerima query
        // yang sudah punya LIMIT/OFFSET, setiap agregatnya ikut terpotong.
        $untukCounter = clone $query;

        [$offset, $length] = self::paging($request);
        self::applyOrder($request, $query, $orderColumns, $keyColumn);

        $rows = $query->offset($offset)->limit($length)->get();
        $data = $mapRow ? $mapRow($rows) : $rows->toArray();

        // Kartu KPI difilter sama seperti tabelnya agar angka di atas dan
        // baris di bawah tidak pernah bertentangan.
        $counterValues = $counters;
        if ($countersResolver !== null) {
            $counterValues = $countersResolver($untukCounter, $term) ?: [];
        }

        return [
            'data' => array_values($data),
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'counters' => $counterValues,
        ];
    }

    /**
     * Jalankan satu agregat di atas query yang sudah difilter.
 *
 * `select()` (bukan `selectRaw()`) karena query asal bisa sudah punya daftar
 * select; `selectRaw()` akan menambahi dan menghasilkan agregat tanpa GROUP BY
 * yang masih menaruh kolom biasa, yang ditolak ONLY_FULL_GROUP_BY.
 */
    public static function agregat(QueryBuilder $query, string $ekspresi, array $binding = []): object
    {
        return $query->select(DB::raw($ekspresi, $binding))->first();
    }

    /** Bungkus hasil query() menjadi respons JSON DataTables + lencana error. */
    public static function respond(Request $request, callable $resolver): JsonResponse
    {
        try {
            $result = $resolver();
        } catch (\Throwable $e) {
            // Gagal diam-diam di server-side = tabel kosong tanpa penjelasan.
            // Log penuh untuk developer, 500 yang bisa dibaca untuk kasir.
            Log::error('ServerTable: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json([
                'data' => [],
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'counters' => [],
                'draw' => (int) $request->query('draw', 0),
                'message' => 'Data gagal dimuat. Coba muat ulang halaman.',
            ], 500);
        }

        return response()->json($result + ['draw' => (int) $request->query('draw', 0)]);
    }

    /**
     * DataTables mengirim `search[value]` (array), kotak pencarian kita
     * mengirim `q` (string), jadi keduanya dibaca dengan `search` diprioritaskan.
     */
    private static function searchTerm(Request $request): string
    {
        $search = $request->query('search');
        if (is_array($search)) {
            $term = (string) ($search['value'] ?? '');
        } elseif (is_string($search)) {
            $term = $search;
        } else {
            $term = '';
        }

        if (trim($term) === '') {
            $term = (string) $request->query('q', '');
        }

        return trim(mb_substr($term, 0, 100));
    }

    /**
     * @param  array<int,string>  $columns
     */
    private static function applySearch(QueryBuilder $query, string $term, array $columns): void
    {
        // Escape wildcard LIKE supaya "%" diketik pengguna dicari sebagai karakter.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        $query->where(function (QueryBuilder $q) use ($columns, $escaped) {
            foreach ($columns as $column) {
                $q->orWhereRaw("{$column} LIKE ? ESCAPE '\\\\'", ['%' . $escaped . '%']);
            }
        });
    }

    /**
     * @param  array<string,string>  $orderColumns
     */
    private static function applyOrder(
        Request $request,
        QueryBuilder $query,
        array $orderColumns,
        ?string $keyColumn
    ): void {
        $orders = [];
        foreach ((array) $request->query('order', []) as $i => $o) {
            $index = (int) ($o['column'] ?? -1);
            $dir = strtolower((string) ($o['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            if (isset($orderColumns[$index])) {
                $orders[] = [$orderColumns[$index], $dir];
            }
        }

        if ($orders === []) {
            $orders = $keyColumn ? [[$keyColumn, 'desc']] : [];
        }

        foreach ($orders as [$column, $dir]) {
            $query->orderBy($column, $dir);
        }

        // Kunci primer selalu diurutkan terakhir supaya pagination stabil.
        if ($keyColumn && count($orders) < 2) {
            $query->orderBy($keyColumn, 'desc');
        }
    }

    /** @return array{0:int,1:int} offset, length */
    private static function paging(Request $request): array
    {
        $length = (int) $request->query('length', 25);
        $start = (int) $request->query('start', 0);

        $length = max(5, min($length, self::MAX_LENGTH));
        $start = max(0, $start);

        return [$start, $length];
    }
}