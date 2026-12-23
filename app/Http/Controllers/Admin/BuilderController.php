<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DynamicField;
use App\Models\DynamicForm;
use App\Models\DynamicSubmission;
use App\Support\Builder\ReportRunner;
use App\Support\Builder\Sources;
use Illuminate\Database\Eloquent\Collection;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One controller for both builders. The routes pass the type ("form" or "report").
 */
class BuilderController extends Controller
{
    public function __construct(protected ReportRunner $runner) {}

    protected function type(Request $request): string
    {
        return $request->route()->defaults['type'];
    }

    /** True when this builder request is for a data report (filters -> table) rather than a fillable form. */
    protected function wantsData(Request $request, DynamicForm $item): bool
    {
        if ($item->type !== DynamicForm::TYPE_REPORT) {
            return false;
        }

        return $item->exists ? $item->isData() : $request->input('kind', $request->query('kind')) === 'data';
    }

    protected function owned(Request $request, DynamicForm $dynamic): DynamicForm
    {
        abort_unless($dynamic->type === $this->type($request), 404);

        return $dynamic;
    }

    // ───────────── list ─────────────

    public function index(Request $request): View
    {
        $type = $this->type($request);

        $items = DynamicForm::where('type', $type)
            ->withCount(['fields', 'submissions', 'submissions as pending_count' => fn ($q) => $q->where('status', DynamicSubmission::PENDING)])
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->latest()->paginate(12)->withQueryString();

        return view('admin.builder.index', compact('type', 'items'));
    }

    // ───────────── build / edit ─────────────

    public function create(Request $request): View
    {
        $type = $this->type($request);

        return view('admin.builder.form', [
            'type' => $type,
            'item' => new DynamicForm(['type' => $type, 'status' => 'active']),
            'kind' => $request->query('kind') === 'data' && $type === 'report' ? 'data' : 'fill',
            'fields' => old('fields', []),
            'columns' => old('columns', []),
            'catalog' => Sources::catalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = DB::transaction(fn () => $this->save($request, new DynamicForm(['type' => $this->type($request), 'created_by' => Auth::id()])));

        return redirect()->route('admin.'.$item->module().'.index')->with('success', ucfirst($item->type).' saved.');
    }

    public function edit(Request $request, DynamicForm $dynamic): View
    {
        $item = $this->owned($request, $dynamic)->load('fields');

        $fields = old('fields', $item->fields->map(fn (DynamicField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'required' => $f->required ? 1 : 0, 'filled_by' => $f->filled_by, 'multiple' => $f->multiple ? 1 : 0,
            'columns' => collect($f->columns ?? [])->map(fn ($c) => [
                'uid' => $c['key'], 'label' => $c['label'], 'type' => $c['type'], 'required' => ! empty($c['required']) ? 1 : 0,
                'options_text' => collect($c['options'] ?? [])->map(fn ($o) => $o['value'] === $o['label'] ? $o['label'] : $o['value'].'|'.$o['label'])->implode("\n"),
            ])->all(),
            'placeholder' => $f->placeholder, 'help' => $f->help, 'options_source' => $f->options_source,
            'options_text' => collect($f->options ?? [])->map(fn ($o) => $o['value'] === $o['label'] ? $o['label'] : $o['value'].'|'.$o['label'])->implode("\n"),
            'source_module' => $f->source_module, 'only_active' => $f->only_active ? 1 : 0,
            'filter_column' => $f->filter_column, 'filter_operator' => $f->filter_operator,
        ])->all());

        return view('admin.builder.form', [
            'type' => $item->type, 'item' => $item, 'kind' => $item->isData() ? 'data' : 'fill', 'fields' => $fields,
            'columns' => old('columns', $item->columns ?? []), 'catalog' => Sources::catalog(),
        ]);
    }

    public function update(Request $request, DynamicForm $dynamic): RedirectResponse
    {
        $item = DB::transaction(fn () => $this->save($request, $this->owned($request, $dynamic)));

        return redirect()->route('admin.'.$item->module().'.index')->with('success', ucfirst($item->type).' updated.');
    }

    public function destroy(Request $request, DynamicForm $dynamic): RedirectResponse
    {
        $this->owned($request, $dynamic)->delete();

        return back()->with('success', 'Deleted.');
    }

    /** Validates the builder form and saves the definition and its fields. */
    protected function save(Request $request, DynamicForm $item): DynamicForm
    {
        $isReport = $this->wantsData($request, $item); // "report" here means a data report; fillable ones behave like forms
        $types = array_keys($isReport ? DynamicField::REPORT_TYPES : DynamicField::FORM_TYPES);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'needs_approval' => ['nullable', 'boolean'],
            'fields' => [$isReport ? 'nullable' : 'required', 'array', 'max:60'],
            'fields.*.label' => ['required', 'string', 'max:120'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.type' => ['required', Rule::in($types)],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.filled_by' => ['nullable', Rule::in(['user', 'approver'])],
            'fields.*.multiple' => ['nullable', 'boolean'],
            'fields.*.columns' => ['nullable', 'array', 'max:'.DynamicField::GROUP_MAX_COLUMNS],
            'fields.*.columns.*.uid' => ['nullable', 'string', 'max:60'],
            'fields.*.columns.*.label' => ['required', 'string', 'max:80'],
            'fields.*.columns.*.type' => ['required', Rule::in(array_keys(DynamicField::COLUMN_TYPES))],
            'fields.*.columns.*.required' => ['nullable', 'boolean'],
            'fields.*.columns.*.options_text' => ['nullable', 'string', 'max:3000'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:190'],
            'fields.*.help' => ['nullable', 'string', 'max:190'],
            'fields.*.options_source' => ['nullable', Rule::in(['static', 'module'])],
            'fields.*.options_text' => ['nullable', 'string', 'max:5000'],
            'fields.*.source_module' => ['nullable', Rule::in(Sources::keys())],
            'fields.*.only_active' => ['nullable', 'boolean'],
            'fields.*.filter_column' => ['nullable', 'string', 'max:60'],
            'fields.*.filter_operator' => ['nullable', 'string', 'max:10'],
        ];
        if ($isReport) {
            $rules['data_source'] = ['required', Rule::in(Sources::keys())];
            $rules['columns'] = ['required', 'array', 'min:1'];
            $rules['columns.*'] = ['string'];
        }

        $data = $request->validate($rules);

        $needsApproval = ! $isReport && (bool) ($data['needs_approval'] ?? false);
        $errors = [];
        $source = $isReport ? $data['data_source'] : null;
        $sourceColumns = $source ? Sources::columns($source) : [];
        $rows = [];
        $usedKeys = [];

        foreach (array_values($data['fields'] ?? []) as $i => $f) {
            $row = [
                'label' => trim($f['label']),
                'type' => $f['type'],
                'required' => (bool) ($f['required'] ?? false),
                'filled_by' => $needsApproval ? ($f['filled_by'] ?? 'user') : 'user',
                'multiple' => in_array($f['type'], ['file', 'group'], true) && (bool) ($f['multiple'] ?? false),
                'placeholder' => $f['placeholder'] ?? null,
                'help' => $f['help'] ?? null,
                'options_source' => 'static',
                'options' => null,
                'columns' => null,
                'source_module' => null,
                'only_active' => (bool) ($f['only_active'] ?? true),
                'filter_column' => null,
                'filter_operator' => null,
                'sort_order' => $i,
            ];

            // The key follows the label ("Select City" -> select_city). If another input of this
            // form already has it, a number is added at the end (select_city_2).
            $key = Str::limit(Str::slug($f['label'], '_') ?: 'field', 50, '');
            $base = $key;
            for ($n = 2; in_array($key, $usedKeys, true); $n++) {
                $key = "{$base}_{$n}";
            }
            $usedKeys[] = $key;
            $row['key'] = $key;
            $row['_id'] = isset($f['id']) ? (int) $f['id'] : null;

            if ($isReport) {
                $col = $f['filter_column'] ?? null;
                if (! isset($sourceColumns[$col])) {
                    $errors["fields.$i.filter_column"] = 'Choose which column this filter applies to.';
                } else {
                    $allowed = Sources::TYPE_OPERATORS[$sourceColumns[$col]['type']];
                    $op = in_array($f['filter_operator'] ?? null, $allowed, true) ? $f['filter_operator'] : $allowed[0];
                    $row['filter_column'] = $col;
                    $row['filter_operator'] = $op;
                }
            }

            if ($row['type'] === 'group') {
                $row = $this->fillColumns($row, $f, $i, $errors);
            }

            if ($row['type'] === 'select' || $row['type'] === 'multiselect') {
                $row = $this->fillChoices($row, $f, $sourceColumns, $i, $errors);
            }

            $rows[] = $row;
        }

        if ($needsApproval && ! in_array('user', array_column($rows, 'filled_by'), true)) {
            $errors['fields'] = 'Add at least one input that the person submitting fills in.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $item->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'needs_approval' => $needsApproval,
            'data_source' => $source,
            'columns' => $isReport ? array_values(array_intersect(array_keys($sourceColumns), $data['columns'])) : null,
        ])->save();

        $this->syncFields($item, $rows);

        // Approval switched on for a form that already has answers: those wait for a decision too.
        if ($needsApproval) {
            $item->submissions()->whereNull('status')->update(['status' => DynamicSubmission::PENDING]);
        }

        return $item;
    }

    /**
     * Saves the inputs in place (so each keeps its id) and, when a key changed because the label
     * changed, renames that key inside the answers already collected, so old answers stay attached.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    protected function syncFields(DynamicForm $item, array $rows): void
    {
        $existing = $item->fields()->get()->keyBy('id');
        $keep = [];
        $renames = []; // old key => new key
        $oldKeys = [];

        // Park every key first so that two inputs can swap or shift keys without a clash.
        foreach ($existing as $field) {
            $oldKeys[$field->id] = $field->key;
            $field->forceFill(['key' => '~'.$field->id])->saveQuietly();
        }

        $nested = []; // field key => [old column key => new column key]

        foreach ($rows as $row) {
            $id = $row['_id'];
            $colRenames = $row['_col_renames'] ?? [];
            unset($row['_id'], $row['_col_renames']);

            if ($colRenames) {
                $nested[$row['key']] = $colRenames;
            }

            if ($id && $existing->has($id)) {
                $existing[$id]->update($row);
                $keep[] = $id;
                if ($oldKeys[$id] !== $row['key']) {
                    $renames[$oldKeys[$id]] = $row['key'];
                }
            } else {
                $keep[] = $item->fields()->create($row)->id;
            }
        }

        // Inputs removed from the form: their old answers must not leak into a new input with the same key.
        foreach ($existing as $id => $field) {
            if (! in_array($id, $keep, true)) {
                $renames[$oldKeys[$id]] = '_removed_'.$oldKeys[$id];
                $field->delete();
            }
        }

        if (($renames || $nested) && ! $item->isData()) {
            $item->submissions()->lazyById(200)->each(function (DynamicSubmission $s) use ($renames, $nested) {
                $new = [];
                foreach ((array) $s->data as $k => $v) {
                    $key = $renames[$k] ?? $k;
                    // A renamed column inside the entries of a "multiple entries" input.
                    if (isset($nested[$key]) && is_array($v)) {
                        $v = array_map(function ($entry) use ($nested, $key) {
                            $out = [];
                            foreach ((array) $entry as $col => $cell) {
                                $out[$nested[$key][$col] ?? $col] = $cell;
                            }

                            return $out;
                        }, $v);
                    }
                    $new[$key] = $v;
                }
                if ($new !== $s->data) {
                    $s->forceFill(['data' => $new])->saveQuietly();
                }
            });
        }
    }

    /**
     * The columns of a "multiple entries" input. A column's key follows its label (unique inside the input);
     * the old key travels in "uid" so answers already collected can be renamed with it.
     */
    protected function fillColumns(array $row, array $f, int $i, array &$errors): array
    {
        $columns = [];
        $used = [];
        $renames = [];

        foreach (array_values($f['columns'] ?? []) as $j => $col) {
            $key = Str::limit(Str::slug($col['label'], '_') ?: 'column', 40, '');
            $base = $key;
            for ($n = 2; in_array($key, $used, true); $n++) {
                $key = "{$base}_{$n}";
            }
            $used[] = $key;

            $options = null;
            if ($col['type'] === 'select') {
                $options = $this->parseOptions($col['options_text'] ?? '');
                if (count($options) < 1) {
                    $errors["fields.$i.columns.$j.options_text"] = 'Add at least one option (one per line).';
                }
            }

            if (! empty($col['uid']) && $col['uid'] !== $key) {
                $renames[$col['uid']] = $key;
            }

            $columns[] = ['key' => $key, 'label' => trim($col['label']), 'type' => $col['type'], 'required' => (bool) ($col['required'] ?? false), 'options' => $options];
        }

        if (! $columns) {
            $errors["fields.$i.columns"] = 'Add at least one column.';
        }

        $row['columns'] = $columns;
        $row['_col_renames'] = $renames;

        return $row;
    }

    /** Works out where a dropdown gets its options from. */
    protected function fillChoices(array $row, array $f, array $sourceColumns, int $i, array &$errors): array
    {
        $col = $sourceColumns[$row['filter_column']] ?? null;
        $source = $f['options_source'] ?? 'static';
        $options = $this->parseOptions($f['options_text'] ?? '');

        // A report filter on a relation or enum column can use that column's own options.
        if ($col && $source === 'static' && ! $options) {
            if ($col['type'] === 'relation') {
                $source = 'module';
                $f['source_module'] = $col['source'];
            } elseif ($col['type'] === 'enum') {
                $options = collect($col['options'])->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all();
            }
        }

        if ($source === 'module') {
            if (! Sources::exists($f['source_module'] ?? null)) {
                $errors["fields.$i.source_module"] = 'Choose which module the dropdown reads from.';
            }
            $row['options_source'] = 'module';
            $row['source_module'] = $f['source_module'] ?? null;
        } else {
            if (count($options) < 1) {
                $errors["fields.$i.options_text"] = 'Add at least one option (one per line).';
            }
            $row['options'] = $options;
        }

        return $row;
    }

    /**
     * One option per line, either "Label" or "value|Label".
     *
     * @return list<array{value: string, label: string}>
     */
    protected function parseOptions(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$value, $label] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : [$line, $line];
            if ($value !== '' && $label !== '' && ! isset($out[$value])) {
                $out[$value] = ['value' => Str::limit($value, 100, ''), 'label' => Str::limit($label, 150, '')];
            }
        }

        return array_slice(array_values($out), 0, 200);
    }

    // ───────────── fill a form ─────────────

    public function show(Request $request, DynamicForm $dynamic): View
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        abort_unless($item->isActive() || Auth::user()->can($item->module().'.edit'), 404);

        if ($item->isData()) {
            return $this->run($request, $item);
        }

        return view('admin.builder.fill', [
            'item' => $item,
            // so that people without access to the answers still see what became of their requests
            'mine' => $item->needs_approval ? $item->submissions()->where('user_id', Auth::id())->with('reviewer:id,name')->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function submit(Request $request, DynamicForm $dynamic): RedirectResponse
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        abort_unless($item->isActive() && ! $item->isData(), 404);

        $this->storeSubmission($item, Auth::id(), $this->answers($request));

        return redirect()->route('admin.'.$item->module().'.show', $item)->with('success', $item->needs_approval ? 'Sent for approval.' : 'Submitted. Thank you!');
    }

    /** Validates and saves one set of answers (shared with the mobile API). Inputs meant for the approver are ignored. */
    public function storeSubmission(DynamicForm $form, int $userId, array $input): DynamicSubmission
    {
        return $form->submissions()->create([
            'user_id' => $userId,
            'data' => $this->validateFields($form, $form->userFields(), $input),
            'status' => $form->needs_approval ? DynamicSubmission::PENDING : null,
        ]);
    }

    /** The answers of a request: text inputs and uploaded files together. */
    public function answers(Request $request): array
    {
        return array_replace((array) $request->input('data', []), (array) $request->file('data', []));
    }

    /**
     * Validates a set of answers against the given inputs of a form and stores its files.
     *
     * @param  Collection<int, DynamicField>  $fields
     * @return array<string, mixed>
     */
    protected function validateFields(DynamicForm $form, Collection $fields, array $input): array
    {
        // The location is taken from the company that was picked, when it was left empty.
        if (($link = $form->loadMissing('fields')->companyLocation()) && $fields->contains(fn ($f) => $f->id === $link[0]->id) && blank($input[$link[0]->key] ?? null)) {
            $picked = $input[$link[1]->key] ?? null;
            if ($picked !== null && $picked !== '') {
                $input[$link[0]->key] = Sources::locations('companies', [$picked])[(int) $picked] ?? null;
            }
        }

        $rules = [];
        foreach ($fields as $field) {
            // One file sent to a "multiple files" input is simply a list of one.
            if ($field->isMultiFile() && ($input[$field->key] ?? null) instanceof UploadedFile) {
                $input[$field->key] = [$input[$field->key]];
            }

            if ($field->isGroup()) {
                // Empty entries are dropped first, so "required" means at least one real entry.
                $input[$field->key] = $field->prepareRows($input[$field->key] ?? null);
                $rules += $field->cellRules();
            }

            $rules["data.{$field->key}"] = $field->rules();
            if ($field->type === 'multiselect' || $field->isMultiFile()) {
                $rules["data.{$field->key}.*"] = $field->itemRules();
            }
        }

        $validator = Validator::make(['data' => $input], $rules);
        $names = $fields->mapWithKeys(fn ($f) => ["data.{$f->key}" => $f->label])->all();
        foreach ($fields->filter->isGroup() as $g) {
            foreach ($g->columnList() as $col) {
                $names["data.{$g->key}.*.{$col['key']}"] = $g->label.' – '.$col['label'];
            }
        }
        $validator->setAttributeNames($names);
        $validator->validate();

        return $fields->mapWithKeys(function ($f) use ($input, $form) {
            $value = $input[$f->key] ?? null;

            if ($f->type === 'file') {
                // Stored privately; only people who can see submissions can download them.
                $store = fn (UploadedFile $file) => [
                    'path' => $file->store("dynamic/{$form->id}"),
                    'name' => Str::limit($file->getClientOriginalName(), 150, ''),
                    'size' => $file->getSize(),
                ];

                if ($f->multiple) {
                    $files = collect(is_array($value) ? $value : [$value])->filter(fn ($v) => $v instanceof UploadedFile);

                    // A list of files, in the order they were sent.
                    return [$f->key => $files->isEmpty() ? null : $files->map($store)->values()->all()];
                }

                return [$f->key => $value instanceof UploadedFile ? $store($value) : null];
            }

            return [$f->key => $f->clean($value)];
        })->all();
    }

    // ───────────── submissions ─────────────

    /** The answers of a form that this user may see: all of them, or only the ones they submitted. */
    protected function visibleSubmissions(DynamicForm $item)
    {
        $query = $item->submissions();

        return Auth::user()->ownsOnly($item->module()) ? $query->where('user_id', Auth::id()) : $query;
    }

    protected function guardSubmission(DynamicForm $item, DynamicSubmission $submission): void
    {
        abort_unless($submission->dynamic_form_id === $item->id, 404);
        abort_if(Auth::user()->ownsOnly($item->module()) && $submission->user_id !== Auth::id(), 404);
    }

    public function submissions(Request $request, DynamicForm $dynamic): View
    {
        $item = $this->owned($request, $dynamic)->load('fields');

        // Forms with approval can be filtered: ?status=pending|approved|denied
        $status = $item->needs_approval && isset(DynamicSubmission::STATUSES[$request->query('status')]) ? $request->query('status') : null;
        $counts = $item->needs_approval ? $this->visibleSubmissions($item)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status') : collect();

        $submissions = $this->visibleSubmissions($item)->with('user:id,name')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.builder.submissions', compact('item', 'submissions', 'status', 'counts'));
    }

    public function exportSubmissions(Request $request, DynamicForm $dynamic): StreamedResponse
    {
        $item = $this->owned($request, $dynamic)->load('fields');

        return $this->csv($item->name.'-submissions', function ($out) use ($item) {
            fputcsv($out, array_merge(['Submitted at', 'Submitted by'], $item->needs_approval ? ['Status', 'Decided by', 'Decided at', 'Note'] : [], $item->fields->pluck('label')->all()));
            $this->visibleSubmissions($item)->with('user:id,name', 'reviewer:id,name')->latest()->lazy(500)->each(function ($s) use ($out, $item) {
                fputcsv($out, array_merge(
                    [$s->created_at->format('Y-m-d H:i'), $s->user?->name],
                    $item->needs_approval ? [$s->statusLabel(), $s->reviewer?->name, $s->reviewed_at?->format('Y-m-d H:i'), $s->review_note] : [],
                    $item->fields->map(fn ($f) => $f->display($s->data[$f->key] ?? null))->all(),
                ));
            });
        });
    }

    /** All visible answers of a form as one PDF (newest first, up to 300). */
    public function pdfSubmissions(Request $request, DynamicForm $dynamic)
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        $limit = 300;
        $submissions = $this->visibleSubmissions($item)->with('user:id,name', 'reviewer:id,name')->latest()->limit($limit + 1)->get();
        $truncated = $submissions->count() > $limit;
        $submissions = $submissions->take($limit);

        return Pdf::download(
            $item->name,
            $submissions->count().' '.Str::plural('answer', $submissions->count()),
            ['Records' => $submissions->count(), 'Prepared by' => Auth::user()->name, 'Email' => Auth::user()->email],
            'pdf.answers',
            compact('item', 'submissions', 'truncated') + ['single' => false, 'metaTitle' => 'Report information'],
        );
    }

    public function pdfSubmission(Request $request, DynamicForm $dynamic, DynamicSubmission $submission)
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        $this->guardSubmission($item, $submission);
        $submission->load('user:id,name', 'reviewer:id,name');

        return Pdf::download(
            $item->name,
            'Record ID: #'.$submission->id,
            ['Submitted at' => $submission->created_at->format('M d, Y, h:i A'), 'Reported by' => $submission->user?->name, 'Email' => $submission->user?->email, 'Status' => $item->needs_approval ? $submission->statusLabel() : null],
            'pdf.answers',
            ['item' => $item, 'submissions' => collect([$submission]), 'single' => true, 'metaTitle' => 'Submission information'],
        );
    }

    public function showSubmission(Request $request, DynamicForm $dynamic, DynamicSubmission $submission): View
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        $this->guardSubmission($item, $submission);

        $siblings = $this->visibleSubmissions($item);

        return view('admin.builder.submission', [
            'item' => $item,
            'submission' => $submission->load('user:id,name,email,role', 'reviewer:id,name'),
            // newer / older answer of the same form, for the previous / next buttons
            'newerId' => (clone $siblings)->where('id', '>', $submission->id)->min('id'),
            'olderId' => (clone $siblings)->where('id', '<', $submission->id)->max('id'),
            'total' => (clone $siblings)->count(),
        ]);
    }

    /** Approves or denies one answer, together with the inputs meant for the approver. Everybody who can see the answers may decide. */
    public function review(Request $request, DynamicForm $dynamic, DynamicSubmission $submission): RedirectResponse
    {
        $item = $this->owned($request, $dynamic)->load('fields');
        abort_unless($item->needs_approval, 404);
        $this->guardSubmission($item, $submission);

        $data = $request->validate([
            'decision' => ['required', Rule::in([DynamicSubmission::APPROVED, DynamicSubmission::DENIED])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $saved = DB::transaction(function () use ($request, $item, $submission, $data) {
            // Locked, so two people cannot decide on the same request at the same moment.
            $s = DynamicSubmission::lockForUpdate()->findOrFail($submission->id);
            if (! $s->isPending()) {
                return false;
            }

            // Required inputs only have to be filled in to approve; a denial may leave them empty.
            $fields = $item->approverFields()->each(function (DynamicField $f) use ($data) {
                $f->required = $f->required && $data['decision'] === DynamicSubmission::APPROVED;
            });

            return $s->update([
                'data' => array_merge((array) $s->data, $this->validateFields($item, $fields, $this->answers($request))),
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['note'] ?? null,
            ]);
        });

        $to = redirect()->route('admin.'.$item->module().'.submissions.show', [$item, $submission]);

        return $saved
            ? $to->with('success', $data['decision'] === DynamicSubmission::APPROVED ? 'Request approved.' : 'Request denied.')
            : $to->with('error', 'Somebody already decided on this request.');
    }

    public function downloadFile(Request $request, DynamicForm $dynamic, DynamicSubmission $submission, string $key)
    {
        $this->owned($request, $dynamic)->load('fields');
        $this->guardSubmission($dynamic, $submission);
        abort_unless($dynamic->fields->contains(fn ($f) => $f->key === $key && $f->type === 'file'), 404);

        // ?i=N picks the Nth file (from 0) of a "multiple files" answer.
        $file = DynamicField::filesOf($submission->data[$key] ?? null)[$request->integer('i')] ?? null;
        abort_unless($file && str_starts_with($file['path'], "dynamic/{$dynamic->id}/") && Storage::exists($file['path']), 404);

        $name = $file['name'] ?? basename($file['path']);

        // ?inline=1 opens images and PDFs in the browser; anything else is always downloaded.
        if ($request->boolean('inline') && in_array(Storage::mimeType($file['path']), ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'], true)) {
            return Storage::response($file['path'], $name, ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'"]);
        }

        return Storage::download($file['path'], $name);
    }

    public function destroySubmission(Request $request, DynamicForm $dynamic, DynamicSubmission $submission): RedirectResponse
    {
        $this->guardSubmission($this->owned($request, $dynamic), $submission);
        $submission->delete();

        return back()->with('success', 'Submission deleted.');
    }

    // ───────────── run a report ─────────────

    protected function run(Request $request, DynamicForm $report): View
    {
        $input = (array) $request->query('f', []);
        $validator = $this->runner->validate($report, $input);
        $ranked = $request->hasAny(['f', 'run']);
        $columns = $this->runner->columns($report);
        $rows = null;

        // Show results straight away, unless a required filter is still empty.
        $needsInput = $report->fields->contains(fn ($f) => $f->required) && ! $ranked;
        if (! $needsInput && ! $validator->fails()) {
            $page = $this->runner->query($report, $input)->paginate(25)->withQueryString();
            $lookups = $this->runner->lookups($columns);
            $rows = $page->through(fn ($m) => $this->runner->row($m, $columns, $lookups));
        }

        return view('admin.builder.run', [
            'item' => $report, 'columns' => $columns, 'rows' => $rows, 'input' => $input,
            'errors' => $ranked ? $validator->errors() : new \Illuminate\Support\MessageBag,
        ]);
    }

    public function export(Request $request, DynamicForm $dynamic): StreamedResponse
    {
        $report = $this->owned($request, $dynamic)->load('fields');
        abort_unless($report->isData(), 404);
        $input = (array) $request->query('f', []);
        $this->runner->validate($report, $input)->validate();

        $columns = $this->runner->columns($report);
        $lookups = $this->runner->lookups($columns);

        return $this->csv($report->name, function ($out) use ($report, $input, $columns, $lookups) {
            fputcsv($out, collect($columns)->pluck('label')->all());
            $this->runner->query($report, $input)->limit(50000)->lazy(500)->each(
                fn ($m) => fputcsv($out, $this->runner->row($m, $columns, $lookups))
            );
        });
    }

    /** The rows of a data report as a PDF (landscape, up to 1000 rows). */
    public function pdf(Request $request, DynamicForm $dynamic)
    {
        $report = $this->owned($request, $dynamic)->load('fields');
        abort_unless($report->isData(), 404);
        $input = (array) $request->query('f', []);
        $this->runner->validate($report, $input)->validate();

        $columns = $this->runner->columns($report);
        $lookups = $this->runner->lookups($columns);
        $limit = 1000;
        $rows = [];
        foreach ($this->runner->query($report, $input)->limit($limit + 1)->get() as $m) {
            $rows[] = $this->runner->row($m, $columns, $lookups);
        }
        $truncated = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $filters = $report->fields->map(function ($f) use ($input) {
            $v = $input[$f->key] ?? null;

            return filled($v) ? $f->label.': '.(is_array($v) ? implode(', ', $v) : $f->display($v)) : null;
        })->filter()->implode('  ·  ');

        return Pdf::download(
            $report->name,
            $report->description ?: null,
            ['Filters' => $filters ?: 'None', 'Records' => count($rows), 'Prepared by' => Auth::user()->name],
            'pdf.report',
            compact('columns', 'rows', 'truncated') + ['metaTitle' => 'Report information'],
            count($columns) > 5 ? 'landscape' : 'portrait',
        );
    }

    protected function csv(string $name, callable $write): StreamedResponse
    {
        $file = Str::slug($name) ?: 'export';

        return response()->streamDownload(function () use ($write) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
            $write($out);
            fclose($out);
        }, $file.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
