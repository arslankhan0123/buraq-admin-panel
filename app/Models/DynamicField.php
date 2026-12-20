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
    ];

    /** Files accepted by upload inputs. */
    public const FILE_TYPES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip';

    public const FILE_MAX_KB = 10240;

    /** Input types a report filter can use. */
    public const REPORT_TYPES = [
        'text' => 'Text',
        'number' => 'Number',
        'date' => 'Date',
        'select' => 'Dropdown',
    ];

    protected $fillable = [
        'dynamic_form_id', 'key', 'label', 'type', 'required', 'placeholder', 'help', 'options_source', 'options',
        'source_module', 'only_active', 'filter_column', 'filter_operator', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'only_active' => 'boolean', 'options' => 'array'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(DynamicForm::class, 'dynamic_form_id');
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
            case 'file':
                $rules[] = 'file';
                $rules[] = 'max:'.self::FILE_MAX_KB;
                $rules[] = 'mimes:'.self::FILE_TYPES;
                break;
            default:
                $rules[] = 'string';
                $rules[] = 'max:255';
        }

        return $rules;
    }

    /** Extra rules for each item of a multi-select. */
    public function itemRules(): array
    {
        return $this->type === 'multiselect' ? [Rule::in(array_keys($this->choices()))] : [];
    }

    /** Turns a validated input value into what gets stored. */
    public function clean(mixed $value): mixed
    {
        return match ($this->type) {
            'checkbox' => (bool) $value,
            'number' => ($value === null || $value === '') ? null : $value + 0,
            'multiselect' => array_values(array_map('strval', (array) ($value ?? []))),
            default => ($value === '' ? null : $value),
        };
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

        if ($this->type === 'file') {
            return is_array($value) ? (string) ($value['name'] ?? '') : '';
        }

        if ($this->isChoice()) {
            $choices = $this->choices(false);

            return collect((array) $value)->map(fn ($v) => $choices[(string) $v] ?? "#{$v} (removed)")->implode(', ');
        }

        return (string) $value;
    }
}
