<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CompanyResource;
use App\Models\Company;
use Illuminate\Http\Request;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CompanyController extends Controller
{
    /** GET /api/companies?search=&status=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $companies = Company::query()
            ->withCount('sites')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('city', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ApiResponse::list('Companies fetched.', 'companies', CompanyResource::collection($companies->getCollection())->resolve(), $companies);
    }

    /** GET /api/companies/{id} (includes the company's sites) */
    public function show(int $id): JsonResponse
    {
        $company = Company::with('sites')->withCount('sites')->findOrFail($id);

        return ApiResponse::success('Company fetched.', ['company' => (new CompanyResource($company))->resolve()]);
    }
}
