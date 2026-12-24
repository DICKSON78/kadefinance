<?php

namespace App\Services\Insurance;

use Illuminate\Support\Facades\DB;

/** Gives each document of an insurer its number, such as POL-2026-00001. */
class Numbers
{
    public static function next(string $table, string $column, string $prefix, int $institutionId): string
    {
        $start = $prefix.'-'.now()->format('Y').'-';
        $last = DB::table($table)->where('institution_id', $institutionId)->where($column, 'like', $start.'%')
            ->orderByRaw("LENGTH({$column}) DESC")->orderByDesc($column)->lockForUpdate()->value($column);

        return $start.str_pad((string) ((int) substr((string) $last, strlen($start)) + 1), 5, '0', STR_PAD_LEFT);
    }
}
