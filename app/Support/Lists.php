<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Search, order and page size of every list.
 *
 * What a list can be searched and sorted by is written in config/lists.php, by model. Only those columns are ever used,
 * whatever the address of the page says.
 */
class Lists
{
    /** The sizes of a page a user can choose. The first one is used until they choose. */
    public const ROWS = [10, 15, 20];

    /** The words for the two directions, by the mark in front of the column: # a number, @ a day, nothing for text. */
    private const DIRECTIONS = ['#' => ['low to high', 'high to low'], '@' => ['oldest first', 'newest first'], '' => ['A to Z', 'Z to A']];

    /** The size chosen on one list is kept for the others until the user signs out. */
    public static function rows(): int
    {
        $asked = request()->integer('per_page');
        if (in_array($asked, self::ROWS, true)) {
            session(['list_rows' => $asked]);

            return $asked;
        }
        $kept = (int) session('list_rows');

        return in_array($kept, self::ROWS, true) ? $kept : self::ROWS[0];
    }

    /** One page of a query, searched and sorted as the address asks. */
    public static function page(Builder $query, bool $search = true, string $pageName = 'page'): ListPage
    {
        $settings = self::settings($query->getModel());
        $prefix = $pageName === 'page' ? '' : $pageName.'_';
        $columns = $search ? ($settings['search'] ?? []) : [];

        if ($columns !== []) {
            self::search($query, self::text($prefix.'search'), $columns);
        }
        $sorts = $settings['sorts'] ?? [];
        if ($chosen = self::chosen($sorts, self::text($prefix.'sort'))) {
            self::sort($query, ...$chosen);
        }
        $page = $query->paginate(self::rows(), pageName: $pageName);

        return self::make($page->getCollection(), $page->total(), $pageName, $sorts, $columns !== []);
    }

    /**
     * The same for rows that were worked out in PHP.
     *
     * @param  array<string, string>  $sorts  words shown => path in the row, marked as in config/lists.php
     */
    public static function rowsOf(Collection $rows, array $sorts = [], string $pageName = 'page'): ListPage
    {
        $prefix = $pageName === 'page' ? '' : $pageName.'_';
        if ($chosen = self::chosen($sorts, self::text($prefix.'sort'))) {
            $rows = $rows->sortBy(fn ($row) => is_string($value = data_get($row, $chosen[0])) ? mb_strtolower($value) : $value, SORT_REGULAR, $chosen[1])->values();
        }
        $page = max(1, request()->integer($pageName));

        return self::make($rows->forPage($page, self::rows())->values(), $rows->count(), $pageName, $sorts, false);
    }

    /**
     * Every word must be found in one of the columns, so "Aisha Juma" finds the first name and the last name.
     *
     * @param  list<string>|null  $columns  the columns of the model when left out
     */
    public static function search(Builder $query, ?string $text, ?array $columns = null): Builder
    {
        $columns ??= self::settings($query->getModel())['search'] ?? [];
        $words = array_slice(preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
        if ($columns === []) {
            return $query;
        }

        $related = collect($columns)->filter(fn (string $column) => str_contains($column, '.'))->groupBy(fn (string $column) => Str::beforeLast($column, '.'));
        $own = array_filter($columns, fn (string $column) => ! str_contains($column, '.'));

        foreach ($words as $word) {
            $like = '%'.str_replace(['|', '%', '_'], ['||', '|%', '|_'], $word).'%';
            $query->where(function (Builder $any) use ($own, $related, $like): void {
                foreach ($own as $column) {
                    self::like($any, $column, $like);
                }
                foreach ($related as $relation => $names) {
                    $any->orWhereHas($relation, fn (Builder $other) => $other->where(function (Builder $one) use ($names, $like): void {
                        foreach ($names as $name) {
                            self::like($one, Str::afterLast($name, '.'), $like);
                        }
                    }));
                }
            });
        }

        return $query;
    }

    /** "|" as the escape sign works the same way in MySQL and SQLite. */
    private static function like(Builder $query, string $column, string $like): void
    {
        $name = $query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column));
        $query->orWhereRaw("{$name} like ? escape '|'", [$like]);
    }

    /** @return array{search?: list<string>, sorts?: array<string, string>} */
    private static function settings(Model $model): array
    {
        return config('lists')[$model::class] ?? [];
    }

    /**
     * @param  array<string, string>  $sorts
     * @return array{0: string, 1: bool}|null the column, and whether the biggest comes first
     */
    private static function chosen(array $sorts, ?string $value): ?array
    {
        $isDown = str_starts_with((string) $value, '-');
        foreach ($sorts as $label => $column) {
            if (Str::slug($label, '_') === ltrim((string) $value, '-')) {
                return [ltrim($column, '#@'), $isDown];
            }
        }

        return null;
    }

    private static function sort(Builder $query, string $column, bool $isDown): void
    {
        $model = $query->getModel();
        $direction = $isDown ? 'desc' : 'asc';
        $query->reorder()->orderBy(str_contains($column, '.') ? self::related($model, $column) : $model->qualifyColumn($column), $direction)
            ->orderBy($model->getQualifiedKeyName(), $direction);
    }

    /** A column of a record this one belongs to, such as loan.client.first_name, as a query to order by. */
    private static function related(Model $model, string $path): Builder
    {
        $name = Str::before($path, '.');
        $rest = Str::after($path, '.');
        /** @var BelongsTo $relation */
        $relation = $model->{$name}();
        $other = $relation->getRelated();

        return $other->newQueryWithoutScopes()->select(str_contains($rest, '.') ? [] : $other->qualifyColumn($rest))
            ->when(str_contains($rest, '.'), fn (Builder $query) => $query->selectSub(self::related($other, $rest), 'sorted'))
            ->whereColumn($other->qualifyColumn($relation->getOwnerKeyName()), $model->qualifyColumn($relation->getForeignKeyName()))->limit(1);
    }

    private static function text(string $name): ?string
    {
        $value = request()->query($name);

        return is_string($value) ? mb_substr($value, 0, 100) : null;
    }

    /** @param  array<string, string>  $sorts */
    private static function make(Collection $rows, int $total, string $pageName, array $sorts, bool $searches): ListPage
    {
        $page = new ListPage($rows, $total, self::rows(), max(1, request()->integer($pageName)), ['path' => request()->url(), 'pageName' => $pageName]);
        $page->withQueryString();
        $page->searches = $searches;
        foreach ($sorts as $label => $column) {
            $mark = in_array($column[0], ['#', '@'], true) ? $column[0] : '';
            $key = Str::slug($label, '_');
            $both = [$key => $label.': '.self::DIRECTIONS[$mark][0], '-'.$key => $label.': '.self::DIRECTIONS[$mark][1]];
            $page->sorts += $mark === '' ? $both : array_reverse($both);
        }

        return $page;
    }
}
