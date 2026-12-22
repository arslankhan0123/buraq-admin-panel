<?php

namespace App\Http\Controllers;

use App\Support\CompanyProfile;
use Illuminate\Support\Facades\Storage;

/** Serves the company logo and favicon (public, so the login page can show them too). */
class BrandController extends Controller
{
    public function logo()
    {
        return $this->file('company_logo');
    }

    public function favicon()
    {
        return $this->file('company_favicon');
    }

    protected function file(string $key)
    {
        $path = CompanyProfile::saved($key);
        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
