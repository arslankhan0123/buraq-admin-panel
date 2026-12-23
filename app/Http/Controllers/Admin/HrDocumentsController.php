<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Policy;
use App\Models\TaxDocument;
use App\Support\EmployeeProfileSections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Settings → HR documents: the policies and the tax document templates every employee profile works with. */
class HrDocumentsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.hr', [
            'policies' => Policy::withCount('signatures')->orderBy('title')->get(),
            'templates' => TaxDocument::withCount('submissions')->orderBy('type')->get(),
        ]);
    }

    protected function fileRule(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:'.EmployeeProfileSections::FILE_MAX_KB, 'mimes:pdf,doc,docx,jpg,jpeg,png'];
    }

    public function storePolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160', Rule::unique('policies', 'title')],
            'description' => ['nullable', 'string', 'max:3000'],
            'document' => $this->fileRule(false),
        ]);
        $file = $request->file('document');

        Policy::create([
            'title' => trim($data['title']), 'description' => $data['description'] ?? null, 'status' => 'active',
            'document' => $file?->store('hr/policies'), 'original_name' => $file ? Str::limit($file->getClientOriginalName(), 150, '') : null,
        ]);

        return back()->with('success', 'Policy added.');
    }

    public function togglePolicy(Policy $policy): RedirectResponse
    {
        $policy->update(['status' => $policy->status === 'active' ? 'inactive' : 'active']);

        return back()->with('success', $policy->title.($policy->status === 'active' ? ' is active.' : ' is switched off (hidden from profiles).'));
    }

    public function destroyPolicy(Policy $policy): RedirectResponse
    {
        $policy->document && Storage::delete($policy->document);
        $policy->delete();

        return back()->with('success', 'Policy deleted.');
    }

    public function policyFile(Policy $policy)
    {
        abort_unless($policy->document && Storage::exists($policy->document), 404);

        return Storage::download($policy->document, $policy->original_name ?: Str::slug($policy->title).'.'.pathinfo($policy->document, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'max:120', Rule::unique('tax_documents', 'type')],
            'file' => $this->fileRule(false),
        ]);
        $file = $request->file('file');

        TaxDocument::create([
            'type' => trim($data['type']),
            'file_path' => $file?->store('hr/tax-templates'), 'original_name' => $file ? Str::limit($file->getClientOriginalName(), 150, '') : null,
        ]);

        return back()->with('success', 'Tax document added. It now shows on every employee profile.');
    }

    public function destroyTemplate(TaxDocument $tax): RedirectResponse
    {
        foreach ($tax->submissions as $s) {
            Storage::delete($s->document_path);
        }
        $tax->file_path && Storage::delete($tax->file_path);
        $tax->delete();

        return back()->with('success', 'Tax document deleted (and what employees sent for it).');
    }

    public function templateFile(TaxDocument $tax)
    {
        abort_unless($tax->file_path && Storage::exists($tax->file_path), 404);

        return Storage::download($tax->file_path, $tax->original_name ?: Str::slug($tax->type).'.'.pathinfo($tax->file_path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }
}
