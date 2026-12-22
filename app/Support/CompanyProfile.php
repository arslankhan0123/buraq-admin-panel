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

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::all()[$key] ?? null;

        return filled($value) ? $value : $default;
    }

    /** The company name, or the application name until one is saved. */
    public static function name(): string
    {
        return (string) self::get('company_name', config('app.name'));
    }

    public static function logoUrl(): ?string
    {
        return self::fileUrl('company_logo', 'brand.logo');
    }

    public static function faviconUrl(): ?string
    {
        return self::fileUrl('company_favicon', 'brand.favicon');
    }

    protected static function fileUrl(string $key, string $route): ?string
    {
        $path = self::get($key);

        return $path && Storage::exists($path) ? route($route, ['v' => substr(md5($path), 0, 8)]) : null;
    }
}
