<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\SiteResource;
use App\Models\Site;
use Illuminate\Http\Request;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SiteController extends Controller
{
    /** GET /api/sites?search=&company_id=&status=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'company_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $sites = Site::query()
            ->with('company:id,name')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('city', 'like', $term));
            })
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ApiResponse::list('Sites fetched.', 'sites', SiteResource::collection($sites->getCollection())->resolve(), $sites);
    }

    /** GET /api/sites/{id} */
    public function show(int $id): JsonResponse
    {
        return ApiResponse::success('Site fetched.', ['site' => (new SiteResource(Site::with('company:id,name')->findOrFail($id)))->resolve()]);
    }
}
