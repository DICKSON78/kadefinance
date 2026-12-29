<?php

namespace App\Services;

use App\Models\JournalEntryLine;
use App\Models\SavedReport;
use App\Support\ReportSources;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Runs the reports that the staff put together. */
class OwnReports
{
    /** What a row can be tested on: name, and the kinds of column it fits. */
    public const TESTS = [
        'is' => ['is', ['text', 'number', 'money', 'date', 'yes']], 'not' => ['is not', ['text', 'number', 'money', 'yes']], 'has' => ['contains', ['text']], 'over' => ['is at least', ['number', 'money', 'date']], 'under' => ['is at most', ['number', 'money', 'date']],
        'past' => ['was in the last days', ['date']], 'coming' => ['is in the next days', ['date']], 'empty' => ['is empty', ['text', 'number', 'money', 'date']], 'filled' => ['is filled in', ['text', 'number', 'money', 'date']],
    ];

    /**
     * @param  array<int|string, mixed>  $answers  Values for the filters that ask each time.
     * @return array{columns: list<array{label: string, type: string}>, rows: list<list<mixed>>, totals: list<float|null>, more: bool}
     */
    public function run(SavedReport $report, array $answers = [], int $limit = 1000): array
    {
        $source = ReportSources::find($report->source) ?? throw new \DomainException('This report has no source any more.');
        // A column that was taken away since is left out.
        $chosen = array_values(array_filter($report->columns, fn (string $column) => isset($source['columns'][$column])));
        $groups = array_values(array_filter($report->group_by ?? [], fn (string $column) => isset($source['columns'][$column])));
        if ($chosen === [] && $groups === []) {
            throw new \DomainException('Choose at least one column.');
        }

        $model = new $source['model'];
        /** @var Builder $query */
        $query = $model->newQuery();
        foreach ($source['joins'] as [$table, $key, $other]) {
            $query->leftJoin($table, $key, '=', $other);
        }
        if ($model instanceof JournalEntryLine) {
            // The lines carry no institution of their own; the journal does.
            $query->whereHas('journal')->where('journal_entries.status', 'Posted');
        }
        foreach ($source['where'] ?? [] as $empty) {
            $query->whereNull($empty);
        }
        $this->filter($query, $source, $report->filters ?? [], $answers, $model->getTable());

        $expressions = [];
        $columns = [];
        foreach ($groups as $column) {
            [$label, , $type] = $source['columns'][$column];
            $expressions[] = $this->expression($source, $column, $model->getTable());
            $columns[] = ['label' => $label, 'type' => $type];
        }
        if ($groups !== []) {
            $grouped = $expressions;
            $expressions[] = 'COUNT(*)';
            $columns[] = ['label' => 'How many', 'type' => 'number'];
            // Text cannot be added up, so only numbers follow a group.
            foreach (array_diff($chosen, $groups) as $column) {
                if (in_array($source['columns'][$column][2], ['number', 'money'], true)) {
                    $expressions[] = 'SUM('.$this->expression($source, $column, $model->getTable()).')';
                    $columns[] = ['label' => $source['columns'][$column][0], 'type' => $source['columns'][$column][2]];
                }
            }
            $query->groupByRaw(implode(', ', $grouped));
        } else {
            foreach ($chosen as $column) {
                $expressions[] = $this->expression($source, $column, $model->getTable());
                $columns[] = ['label' => $source['columns'][$column][0], 'type' => $source['columns'][$column][2]];
            }
        }
        foreach ($expressions as $i => $expression) {
            $query->selectRaw("{$expression} as c{$i}");
        }

        $sort = array_search($report->sort_by, $groups ?: $chosen, true);
        $query->orderByRaw('c'.($sort === false ? 0 : $sort).($report->sort_down ? ' desc' : ''));
        $found = $query->toBase()->limit($limit + 1)->get()->map(fn (object $row) => array_values((array) $row))->all();
        $more = count($found) > $limit;
        $rows = array_slice($found, 0, $limit);

        return [
            'columns' => $columns, 'rows' => $rows, 'more' => $more,
            'totals' => array_map(fn (int $i) => $columns[$i]['type'] === 'money' || $columns[$i]['label'] === 'How many' ? round((float) array_sum(array_column($rows, $i)), 2) : null, array_keys($columns)),
        ];
    }

    /**
     * The same report as lines of a spreadsheet, headings first.
     *
     * @param  array<int|string, mixed>  $answers
     * @return list<list<mixed>>
     */
    public function lines(SavedReport $report, array $answers = []): array
    {
        $result = $this->run($report, $answers, 50000);
        $yes = array_keys(array_filter($result['columns'], fn (array $column) => $column['type'] === 'yes'));

        return [array_column($result['columns'], 'label'), ...array_map(function (array $row) use ($yes): array {
            foreach ($yes as $i) {
                $row[$i] = $row[$i] === null ? '' : ($row[$i] ? 'Yes' : 'No');
            }

            return $row;
        }, $result['rows'])];
    }

    /** What is wrong with the choices of a report; null when it can run. */
    public function problem(SavedReport $report): ?string
    {
        $source = ReportSources::find($report->source);
        if (! $source) {
            return 'Choose what the report is about.';
        }
        foreach ([...$report->columns, ...($report->group_by ?? [])] as $column) {
            if (! isset($source['columns'][$column])) {
                return 'One of the columns does not belong to '.strtolower($source['name']).'.';
            }
        }
        foreach ($report->filters ?? [] as $filter) {
            $type = $source['columns'][$filter['column'] ?? ''][2] ?? null;
            $test = self::TESTS[$filter['test'] ?? ''] ?? null;
            if (! $type || ! $test || ! in_array($type, $test[1], true)) {
                return 'One of the conditions does not fit its column.';
            }
        }
        try {
            $this->run($report, limit: 1);
        } catch (\DomainException $problem) {
            return $problem->getMessage();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<array<string, mixed>>  $filters
     * @param  array<int|string, mixed>  $answers
     */
    private function filter(Builder $query, array $source, array $filters, array $answers, string $table): void
    {
        foreach ($filters as $i => $filter) {
            if (! isset($source['columns'][$filter['column']])) {
                continue;
            }
            $type = $source['columns'][$filter['column']][2];
            $value = ($filter['ask'] ?? false) && filled($answers[$i] ?? null) ? $answers[$i] : ($filter['value'] ?? null);
            $column = $this->expression($source, $filter['column'], $table);
            $date = "substr({$column}, 1, 10)";
            if (in_array($filter['test'], ['empty', 'filled'], true)) {
                $blank = "{$column} is null".($type === 'text' ? " or {$column} = ''" : '');
                $query->whereRaw($filter['test'] === 'empty' ? "({$blank})" : "not ({$blank})");

                continue;
            }
            if (blank($value)) {
                continue;
            }
            if ($type === 'yes') {
                $value = in_array(strtolower((string) $value), ['1', 'yes', 'true'], true) ? 1 : 0;
            }
            // A driver may send a number as text; adding nothing to it makes it a number again.
            $place = in_array($type, ['number', 'money', 'yes'], true) ? '? + 0' : '?';
            [$sql, $values] = match ($filter['test']) {
                'is' => $type === 'date' ? ["{$date} = ?", [$value]] : ["{$column} = {$place}", [$value]],
                'not' => ["({$column} is null or {$column} <> {$place})", [$value]],
                'has' => ["{$column} like ?", ['%'.addcslashes((string) $value, '%_\\').'%']],
                'over' => $type === 'date' ? ["{$date} >= ?", [$value]] : ["{$column} >= {$place}", [(float) $value]],
                'under' => $type === 'date' ? ["{$date} <= ?", [$value]] : ["{$column} <= {$place}", [(float) $value]],
                'past' => ["{$date} between ? and ?", [today()->subDays((int) $value)->toDateString(), today()->toDateString()]],
                'coming' => ["{$date} between ? and ?", [today()->toDateString(), today()->addDays((int) $value)->toDateString()]],
            };
            $query->whereRaw($sql, $values);
        }
    }

    /** @param  array<string, mixed>  $source */
    private function expression(array $source, string $column, string $table): string
    {
        $expression = $source['columns'][$column][1];
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        if (str_starts_with($expression, 'extra:')) {
            [, $form, $key] = explode(':', $expression);
            $answer = $mysql ? "json_unquote(json_extract(x.data, '$.{$key}'))" : "json_extract(x.data, '$.{$key}')";

            return '(select '.$answer.' from extra_rows x where x.extra_form_id = '.(int) $form." and x.record_id = {$table}.id limit 1)".($source['columns'][$column][2] === 'number' ? ' + 0' : '');
        }

        return $mysql && str_contains($expression, '||') ? 'concat('.str_replace(' || ', ', ', $expression).')' : $expression;
    }
}
