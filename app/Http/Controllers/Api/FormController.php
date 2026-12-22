<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Admin\BuilderController;
use App\Http\Controllers\Controller;
use App\Models\DynamicField;
use App\Models\DynamicForm;
use App\Models\DynamicSubmission;
use App\Support\ApiResponse;
use App\Support\Builder\ReportRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Dynamic forms and reports for the mobile app. */
class FormController extends Controller
{
    public function __construct(protected ReportRunner $runner, protected BuilderController $builder) {}

    protected function find(string $type, int $id): DynamicForm
    {
        return DynamicForm::where('type', $type)->where('status', 'active')->with('fields')->findOrFail($id);
    }

    protected function describe(DynamicForm $form, bool $withFields = true): array
    {
        $out = [
            'id' => $form->id,
            'type' => $form->type,
            'name' => $form->name,
            'description' => $form->description,
            // 'fill' = filled in and submitted (forms, report forms); 'data' = run with filters
            'kind' => $form->isData() ? 'data' : 'fill',
            // true = an answer starts as "pending" and is approved or denied in the admin panel
            'needs_approval' => (bool) $form->needs_approval,
        ];

        if ($withFields) {
            // Inputs meant for the approver are not listed: the app must not show them.
            $out['fields'] = $form->userFields()->map(fn (DynamicField $f) => [
                'key' => $f->key,
                'label' => $f->label,
                'type' => $f->type,
                'required' => $f->required,
                // file inputs only: true = the app may send several files in data[KEY][]
                'multiple' => $f->isMultiFile() || ($f->type === 'group' && $f->multiple),
                // "group" inputs only: the columns of each entry (key, label, type, required, options)
                'columns' => $f->isGroup() ? collect($f->columnList())->map(fn ($c) => ['key' => $c['key'], 'label' => $c['label'], 'type' => $c['type'], 'required' => (bool) $c['required'], 'options' => $c['type'] === 'select' ? collect(DynamicField::columnChoices($c))->map(fn ($l, $v) => ['value' => (string) $v, 'label' => $l])->values() : null])->values() : null,
                'placeholder' => $f->placeholder,
                'help' => $f->help,
                // Read from the database on every call, so new records appear straight away.
                'options' => $f->isChoice()
                    ? collect($f->choices())->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()
                    : null,
            ])->values();
        }

        return $out;
    }

    /** GET /api/forms */
    public function forms(Request $request): JsonResponse
    {

        return ApiResponse::list('Forms fetched.', 'forms', DynamicForm::where('type', 'form')->where('status', 'active')->orderBy('name')->get()
            ->map(fn ($f) => $this->describe($f, false)));
    }

    /** GET /api/forms/{id}: the form with its inputs and current dropdown options. */
    public function showForm(Request $request, int $id): JsonResponse
    {

        return ApiResponse::success('Form fetched.', ['form' => $this->describe($this->find('form', $id))]);
    }

    /** POST /api/forms/{id}/submissions  body: {"data": {"<key>": value, ...}} */
    public function submit(Request $request, int $id): JsonResponse
    {
        return $this->store($request, 'form', $id);
    }

    /** POST /api/reports/{id}/submissions: submit a report form (same body as a form). */
    public function submitReport(Request $request, int $id): JsonResponse
    {
        return $this->store($request, 'report', $id);
    }

    protected function store(Request $request, string $type, int $id): JsonResponse
    {
        $form = $this->find($type, $id);

        if ($form->isData()) {
            return ApiResponse::error('This report lists data and cannot be submitted. Use /reports/{id}/run.', 'not_fillable', 422);
        }

        $submission = $this->builder->storeSubmission($form, $request->user()->id, $this->builder->answers($request));

        return ApiResponse::success($form->needs_approval ? 'Sent for approval.' : 'Submitted.', ['submission' => ['id' => $submission->id, 'status' => $submission->status]], 201);
    }

    /** GET /api/forms/{id}/submissions?status=&per_page=: the signed-in user's own answers and their approval status. */
    public function mySubmissions(Request $request, int $id): JsonResponse
    {
        return $this->own($request, 'form', $id);
    }

    /** GET /api/reports/{id}/submissions: the same for a report form. */
    public function myReportSubmissions(Request $request, int $id): JsonResponse
    {
        return $this->own($request, 'report', $id);
    }

    protected function own(Request $request, string $type, int $id): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(array_keys(DynamicSubmission::STATUSES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $form = $this->find($type, $id);
        $page = $form->submissions()->where('user_id', $request->user()->id)->with('reviewer:id,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')->paginate($request->integer('per_page', 25))->withQueryString();

        return ApiResponse::list('Submissions fetched.', 'submissions', $page->getCollection()->map(fn (DynamicSubmission $s) => [
            'id' => $s->id,
            'status' => $s->status,
            'submitted_at' => $s->created_at->toIso8601String(),
            'reviewed_by' => $s->reviewer?->name,
            'reviewed_at' => $s->reviewed_at?->toIso8601String(),
            'review_note' => $s->review_note,
            'answers' => $this->readable($form->userFields(), $s),
            'approver_answers' => $s->reviewed_at ? $this->readable($form->approverFields(), $s) : [],
        ]), $page);
    }

    /** Answers as text: dropdowns show their label, files their name. */
    protected function readable(iterable $fields, DynamicSubmission $s): array
    {
        return collect($fields)->map(fn (DynamicField $f) => ['key' => $f->key, 'label' => $f->label, 'value' => $f->display($s->data[$f->key] ?? null)])->values()->all();
    }

    /** GET /api/reports */
    public function reports(Request $request): JsonResponse
    {

        return ApiResponse::list('Reports fetched.', 'reports', DynamicForm::where('type', 'report')->where('status', 'active')->orderBy('name')->get()
            ->map(fn ($f) => $this->describe($f, false)));
    }

    /** GET /api/reports/{id}: the report with its filters and current dropdown options. */
    public function showReport(Request $request, int $id): JsonResponse
    {

        return ApiResponse::success('Report fetched.', ['report' => $this->describe($this->find('report', $id))]);
    }

    /** GET /api/reports/{id}/run?f[<key>]=value&per_page= */
    public function run(Request $request, int $id): JsonResponse
    {
        $report = $this->find('report', $id);

        if (! $report->isData()) {
            return ApiResponse::error('This report is a form to fill in. Submit it with POST /reports/{id}/submissions.', 'not_runnable', 422);
        }

        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        $input = (array) $request->query('f', []);
        $this->runner->validate($report, $input)->validate();

        $columns = $this->runner->columns($report);
        $lookups = $this->runner->lookups($columns);
        $page = $this->runner->query($report, $input)->paginate($request->integer('per_page', 25))->withQueryString();

        return ApiResponse::list('Report generated.', 'rows',
            $page->getCollection()->map(fn ($m) => array_combine(array_keys($columns), $this->runner->row($m, $columns, $lookups))),
            $page,
            ['report' => ['id' => $report->id, 'name' => $report->name], 'columns' => collect($columns)->map(fn ($c, $key) => ['key' => $key, 'label' => $c['label']])->values()],
        );
    }
}
