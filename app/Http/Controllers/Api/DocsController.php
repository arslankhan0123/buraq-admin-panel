<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiDocs;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Public documentation page for the mobile API: /api/documentation */
class DocsController extends Controller
{
    public function index(): View
    {
        abort_unless(config('api_docs.enabled'), 404);

        return view('api-docs', [
            'groups' => ApiDocs::groups(),
            'commonErrors' => ApiDocs::commonErrors(),
            'baseUrl' => rtrim(url('/api'), '/'),
            'hasPostman' => is_file(base_path('docs/Buraq-API.postman_collection.json')),
        ]);
    }

    public function postman(): BinaryFileResponse
    {
        abort_unless(config('api_docs.enabled'), 404);

        $file = base_path('docs/Buraq-API.postman_collection.json');
        abort_unless(is_file($file), 404);

        return response()->download($file, 'Buraq-API.postman_collection.json', ['Content-Type' => 'application/json']);
    }
}
