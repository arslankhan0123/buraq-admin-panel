<?php

namespace App\Models;

use App\Support\Builder\Sources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

class DynamicField extends Model
{
    /** Input types a form can use. */
    public const FORM_TYPES = [
        'text' => 'Text',
        'textarea' => 'Long text',
        'number' => 'Number',
        'email' => 'Email',
        'date' => 'Date',
        'select' => 'Dropdown',
        'multiselect' => 'Multi-select dropdown',
        'checkbox' => 'Checkbox (yes / no)',
        'file' => 'File / image upload',
        'group' => 'Multiple entries (table)',
    ];

    /** Column types inside a "multiple entries" input. */
    public const COLUMN_TYPES = [
        'text' => 'Text',
        'textarea' => 'Long text',
        'number' => 'Number',
        'date' => 'Date',
        'time' => 'Time',
        'select' => 'Dropdown',
    ];

    public const GROUP_MAX_ROWS = 100;

    public const GROUP_MAX_COLUMNS = 12;

    /** Files accepted by upload inputs. */
    public const FILE_TYPES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip';

    public const FILE_MAX_KB = 10240;

    /** Most files one answer may hold in a "multiple files" input. */
    public const FILE_MAX_FILES = 10;

    /** Input types a report filter can use. */
    public const REPORT_TYPES = [
        'text' => 'Text',
        'number' => 'Number',
        'date' => 'Date',
        'select' => 'Dropdown',
    ];

    protected $fillable = [
        'dynamic_form_id', 'key', 'label', 'type', 'required', 'filled_by', 'multiple', 'placeholder', 'help', 'options_source', 'options', 'columns',
        'source_module', 'only_active', 'filter_column', 'filter_operator', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'multiple' => 'boolean', 'only_active' => 'boolean', 'options' => 'array', 'columns' => 'array'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(DynamicForm::class, 'dynamic_form_id');
    }

    /** Filled in by the person who approves, never by the person who submits. */
    public function isForApprover(): bool
    {
        return $this->filled_by === 'approver';
    }

    public function isChoice(): bool
    {
        return in_array($this->type, ['select', 'multiselect'], true);
    }

    /**
     * The values a user may pick, read live from the database for module dropdowns.
     *
     * @param  bool  $activeOnly  false when showing an old answer (the user may be inactive by now)
     * @return array<string, string> value => label
     */
    public function choices(bool $activeOnly = true): array
    {
        if (! $this->isChoice()) {
            return [];
        }

        if ($this->options_source === 'module' && Sources::exists($this->source_module)) {
            return collect(Sources::options($this->source_module, $activeOnly && $this->only_active))
                ->mapWithKeys(fn ($label, $id) => [(string) $id => $label])->all();
        }

        return collect($this->options ?? [])->mapWithKeys(fn ($o) => [(string) $o['value'] => $o['label']])->all();
    }

    /** Laravel validation rules for the value of this field (used for both forms and report filters). */
    public function rules(): array
    {
        $rules = [$this->required ? 'required' : 'nullable'];

        if ($this->followsCompany()) {
            return array_merge($rules, ['string', 'max:500']);
        }

        switch ($this->type) {
            case 'number':
                $rules[] = 'numeric';
                break;
            case 'email':
                $rules[] = 'email';
                $rules[] = 'max:190';
                break;
            case 'date':
                $rules[] = 'date';
                break;
            case 'textarea':
                $rules[] = 'string';
                $rules[] = 'max:5000';
                break;
            case 'select':
                $rules[] = Rule::in(array_keys($this->choices()));
                break;
            case 'multiselect':
                $rules[] = 'array';
                break;
            case 'checkbox':
                $rules = ['nullable', 'boolean'];
                break;
            case 'group':
                $rules[] = 'array';
                $rules[] = 'max:'.($this->multiple ? self::GROUP_MAX_ROWS : 1);
                break;
            case 'file':
                if ($this->multiple) {
                    $rules[] = 'array';
                    $rules[] = 'max:'.self::FILE_MAX_FILES;
                } else {
                    $rules = array_merge($rules, $this->fileRules());
                }
                break;
            default:
                $rules[] = 'string';
                $rules[] = 'max:255';
        }

        return $rules;
    }

    /** True for the "Location" input that follows the company picked in the same form (it takes text, whatever its type). */
    public function followsCompany(): bool
    {
        return $this->form && ($link = $this->form->loadMissing('fields')->companyLocation()) && $link[0]->id === $this->id;
    }

    public function isGroup(): bool
    {
        return $this->type === 'group';
    }

    /** @return list<array{key: string, label: string, type: string, required: bool, options: ?array}> */
    public function columnList(): array
    {
        return array_values($this->columns ?? []);
    }

    /** @return array<string, string> value => label for a dropdown column */
    public static function columnChoices(array $column): array
    {
        return collect($column['options'] ?? [])->mapWithKeys(fn ($o) => [(string) $o['value'] => $o['label']])->all();
    }

    /**
     * Turns whatever was sent for a "multiple entries" input into a clean list of rows:
     * only known columns, trimmed text, completely empty rows dropped.
     *
     * @return list<array<string, mixed>>
     */
    public function prepareRows(mixed $value): array
    {
        if (is_string($value) && ($decoded = json_decode($value, true)) !== null) {
            $value = $decoded;
        }

        if (! is_array($value) || $value === []) {
            return [];
        }

        // One row sent without the outer list: {"time_range": "...", "summary": "..."}
        if (! array_is_list($value) && collect($value)->every(fn ($v) => ! is_array($v))) {
            $value = [$value];
        }

        $keys = array_column($this->columnList(), 'key');
        $rows = [];
        foreach ($value as $row) {
            if (! is_array($row)) {
                continue;
            }
            $clean = [];
            foreach ($keys as $key) {
                $cell = $row[$key] ?? null;
                $clean[$key] = is_scalar($cell) ? (trim((string) $cell) === '' ? null : trim((string) $cell)) : null;
            }
            if (array_filter($clean, fn ($v) => $v !== null) !== []) {
                $rows[] = $clean;
            }
        }

        // A single-entry input keeps just the first entry.
        return $this->multiple ? $rows : array_slice($rows, 0, 1);
    }

    /**
     * Rules for every cell of a "multiple entries" input.
     *
     * @return array<string, list<mixed>> "data.<key>.*.<column>" => rules
     */
    public function cellRules(): array
    {
        $rules = [];
        foreach ($this->columnList() as $col) {
            $r = [($col['required'] ?? false) ? 'required' : 'nullable'];
            $r = array_merge($r, match ($col['type']) {
                'number' => ['numeric'],
                'date' => ['date'],
                'time' => ['date_format:H:i'],
                'textarea' => ['string', 'max:2000'],
                'select' => [Rule::in(array_keys(self::columnChoices($col)))],
                default => ['string', 'max:255'],
            });
            $rules["data.{$this->key}.*.{$col['key']}"] = $r;
        }

        return $rules;
    }

    /** Rules for one uploaded file. */
    public function fileRules(): array
    {
        return ['file', 'max:'.self::FILE_MAX_KB, 'mimes:'.self::FILE_TYPES];
    }

    /** True for an upload input that takes several files. */
    public function isMultiFile(): bool
    {
        return $this->type === 'file' && $this->multiple;
    }

    /** Extra rules for each item of a multi-select or each file of a multi-file input. */
    public function itemRules(): array
    {
        if ($this->type === 'multiselect') {
            return [Rule::in(array_keys($this->choices()))];
        }

        return $this->isMultiFile() ? array_merge(['required'], $this->fileRules()) : [];
    }

    /**
     * The stored files of an answer as a list, whatever shape it was saved in
     * (one file from before the input became "multiple", or a list of files).
     *
     * @return list<array{path: string, name?: string, size?: int}>
     */
    public static function filesOf(mixed $value): array
    {
        if (! is_array($value) || $value === []) {
            return [];
        }

        $list = isset($value['path']) ? [$value] : $value;

        return array_values(array_filter($list, fn ($f) => is_array($f) && ! empty($f['path'])));
    }

    /** Turns a validated input value into what gets stored. */
    public function clean(mixed $value): mixed
    {
        return match ($this->type) {
            'checkbox' => (bool) $value,
            'number' => ($value === null || $value === '') ? null : $value + 0,
            'multiselect' => array_values(array_map('strval', (array) ($value ?? []))),
            'group' => $this->cleanRows($value),
            default => ($value === '' ? null : $value),
        };
    }

    /** Rows ready to store: numbers become numbers; no rows at all is stored as null. */
    protected function cleanRows(mixed $value): ?array
    {
        $types = array_column($this->columnList(), 'type', 'key');
        $rows = collect((array) $value)->map(fn ($row) => collect($row)->map(
            fn ($cell, $key) => ($cell !== null && ($types[$key] ?? null) === 'number') ? $cell + 0 : $cell
        )->all())->values()->all();

        return $rows === [] ? null : $rows;
    }

    /** One stored cell as text (dropdown cells show their label). */
    public function cellText(array $column, mixed $cell): string
    {
        if ($cell === null || $cell === '') {
            return '';
        }

        return $column['type'] === 'select' ? (self::columnChoices($column)[(string) $cell] ?? (string) $cell) : (string) $cell;
    }

    /** A stored value as text for tables and CSV; dropdown values are looked up live. */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return $this->type === 'checkbox' ? 'No' : '';
        }

        if ($this->type === 'checkbox') {
            return $value ? 'Yes' : 'No';
        }

        if ($this->isGroup()) {
            return collect((array) $value)->map(fn ($row) => collect($this->columnList())
                ->map(fn ($col) => $this->cellText($col, $row[$col['key']] ?? null))->filter(fn ($t) => $t !== '')->implode(' · '))
                ->implode("\n");
        }

        if ($this->type === 'file') {
            return collect(self::filesOf($value))->map(fn ($f) => (string) ($f['name'] ?? basename($f['path'])))->implode(', ');
        }

        if ($this->followsCompany()) {
            return (string) $value;
        }

        if ($this->isChoice()) {
            $choices = $this->choices(false);

            return collect((array) $value)->map(fn ($v) => $choices[(string) $v] ?? "#{$v} (removed)")->implode(', ');
        }

        return (string) $value;
    }
}
