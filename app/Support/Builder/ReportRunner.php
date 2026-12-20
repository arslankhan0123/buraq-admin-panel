<?php

namespace App\Support\Builder;

use App\Models\DynamicForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/** Runs a report: applies the filters the user entered to the report's data source. */
class ReportRunner
{
    /** Validates the filter input. Returns the validator so callers can show the errors. */
    public function validate(DynamicForm $report, array $input): \Illuminate\Validation\Validator
    {
        $rules = [];
        foreach ($report->fields as $field) {
            $rules["f.{$field->key}"] = $field->rules();
        }

        return Validator::make(['f' => $input], $rules);
    }

    /** The query with every filled-in filter applied. */
    public function query(DynamicForm $report, array $input): Builder
    {
        $query = Sources::query($report->data_source);
        $columns = Sources::columns($report->data_source);

        foreach ($report->fields as $field) {
            $value = $input[$field->key] ?? null;
            $column = $field->filter_column;

            if ($value === null || $value === '' || ! isset($columns[$column])) {
                continue;
            }

            $isDate = in_array($columns[$column]['type'], ['date', 'datetime'], true);

            match ($field->filter_operator) {
                'like' => $query->where($column, 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $value).'%'),
                'gte' => $isDate ? $query->whereDate($column, '>=', $value) : $query->where($column, '>=', $value),
                'lte' => $isDate ? $query->whereDate($column, '<=', $value) : $query->where($column, '<=', $value),
                'gt' => $query->where($column, '>', $value),
                'lt' => $query->where($column, '<', $value),
                default => $isDate ? $query->whereDate($column, $value) : $query->where($column, $value),
            };
        }

        return $query->orderByDesc('id');
    }

    /**
     * The columns the report shows, in the order of the data source.
     *
     * @return array<string, array<string, mixed>> column => definition
     */
    public function columns(DynamicForm $report): array
    {
        $all = Sources::columns($report->data_source);
        $chosen = $report->columns ?? [];

        return array_intersect_key($all, array_flip($chosen));
    }

    /**
     * Turns a model into a flat row of display text, in the order of $columns.
     *
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, array<int, string>>  $lookups  source => [id => label], from lookups()
     * @return list<string>
     */
    public function row($model, array $columns, array $lookups): array
    {
        $row = [];
        foreach ($columns as $name => $def) {
            $value = $model->{$name};

            $row[] = match (true) {
                $value === null || $value === '' => '',
                $def['type'] === 'enum' => $def['options'][$value] ?? (string) $value,
                $def['type'] === 'relation' => $lookups[$def['source']][$value] ?? "#{$value}",
                $def['type'] === 'datetime' => $value->format('Y-m-d H:i'),
                $def['type'] === 'date' => $value->format('Y-m-d'),
                default => (string) $value,
            };
        }

        return $row;
    }

    /** Label lookups for the relation columns that are shown (one query per source). */
    public function lookups(array $columns): array
    {
        $out = [];
        foreach ($columns as $def) {
            if ($def['type'] === 'relation' && ! isset($out[$def['source']])) {
                $out[$def['source']] = Sources::options($def['source'], false);
            }
        }

        return $out;
    }
}
