<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * The details of the company that runs this panel (Settings → Company details):
 * name, contact data, logo and favicon. Stored as ordinary settings, read once per request.
 */
class CompanyProfile
{
    /** Text settings, in the order they appear on the form. */
    public const FIELDS = [
        'company_name', 'company_legal_name', 'company_tagline', 'company_email', 'company_phone', 'company_mobile',
        'company_website', 'company_registration_no', 'company_tax_no', 'company_address', 'company_city',
        'company_state', 'company_postal_code', 'company_country', 'company_facebook', 'company_instagram',
        'company_linkedin', 'company_about',
    ];

    /** File settings: setting key => [folder name, max size in KB, allowed extensions]. */
    public const FILES = [
        'company_logo' => ['logo', 2048, 'png,jpg,jpeg,webp,gif'],
        'company_favicon' => ['favicon', 512, 'png,jpg,jpeg,ico,gif,webp'],
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        // Kept on the current request, so it is read once per page and never leaks between requests.
        $bag = request()->attributes;
        if (! $bag->has('company_profile')) {
            $bag->set('company_profile', Setting::many([...self::FIELDS, ...array_keys(self::FILES)]));
        }

        return $bag->get('company_profile');
    }

    public static function forget(): void
    {
        request()->attributes->remove('company_profile');
    }

    /** What is shown until something is saved (config/company.php). */
    public static function defaultFor(string $key): ?string
    {
        $default = config('company.'.substr($key, strlen('company_')));

        return filled($default) ? (string) $default : null;
    }

    /** The saved value, else the default from config/company.php, else $default. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::all()[$key] ?? null;

        return filled($value) ? $value : (self::defaultFor($key) ?? $default);
    }

    /** Only what was really saved (the form shows this, with the defaults as placeholders). */
    public static function saved(string $key): mixed
    {
        $value = self::all()[$key] ?? null;

        return filled($value) ? $value : null;
    }

    /** Every text detail, saved or default, keyed without the "company_" prefix. @return array<string, string|null> */
    public static function details(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($k) => [substr($k, strlen('company_')) => self::get($k)])->all();
    }

    /** The company name (the default is "Buraq"). */
    public static function name(): string
    {
        return (string) self::get('company_name', config('app.name'));
    }

    /** The uploaded logo, or the built-in Buraq logo. */
    public static function logoUrl(): string
    {
        return self::customLogoUrl() ?? asset('brand/buraq-logo.png').'?v=2';
    }

    public static function faviconUrl(): string
    {
        return self::customFaviconUrl() ?? asset('brand/favicon.ico').'?v=2';
    }

    /** Only when the company uploaded its own. */
    public static function customLogoUrl(): ?string
    {
        return self::fileUrl('company_logo', 'brand.logo');
    }

    public static function customFaviconUrl(): ?string
    {
        return self::fileUrl('company_favicon', 'brand.favicon');
    }

    /** The logo as a data: URI, so a PDF can carry it without fetching anything. */
    public static function logoDataUri(): ?string
    {
        $path = self::saved('company_logo');
        if ($path && Storage::exists($path)) {
            $mime = Storage::mimeType($path) ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode(Storage::get($path));
        }

        $default = public_path('brand/buraq-logo.png');

        return is_file($default) ? 'data:image/png;base64,'.base64_encode(file_get_contents($default)) : null;
    }

    protected static function fileUrl(string $key, string $route): ?string
    {
        $path = self::saved($key);

        return $path && Storage::exists($path) ? route($route, ['v' => substr(md5($path), 0, 8)]) : null;
    }
}
