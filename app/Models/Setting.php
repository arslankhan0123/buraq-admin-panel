<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Key/value settings stored in the database (e.g. SMTP).
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /** Keys whose values are stored encrypted. */
    public const ENCRYPTED = ['smtp_password'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::query()->where('key', $key)->value('value');

        if ($value === null) {
            return $default;
        }

        if (in_array($key, self::ENCRYPTED, true)) {
            try {
                return Crypt::decryptString($value);
            } catch (\Throwable) {
                return $default;
            }
        }

        return $value;
    }

    public static function put(string $key, mixed $value): void
    {
        if ($value !== null && in_array($key, self::ENCRYPTED, true)) {
            $value = Crypt::encryptString((string) $value);
        }

        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** @return array<string, mixed> */
    public static function many(array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => static::get($k)])->all();
    }
}
