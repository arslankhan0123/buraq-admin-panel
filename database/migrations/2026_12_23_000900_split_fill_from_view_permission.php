<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Forms and reports used to have one "view" permission that also meant "fill in / run".
     * It is now two: "view" (see the list) and "fill". Keep what people could do before:
     * everybody with "view" gets "fill" too, and anybody with any permission in the module gets "view".
     */
    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($user) {
            $keys = json_decode($user->permissions, true);
            if (! is_array($keys)) {
                return;
            }

            $new = $keys;
            foreach (['forms', 'reports'] as $module) {
                if (in_array("{$module}.view", $keys, true)) {
                    $new[] = "{$module}.fill";
                }
                if (collect($keys)->contains(fn ($k) => str_starts_with($k, "{$module}."))) {
                    $new[] = "{$module}.view";
                }
            }

            $new = array_values(array_unique($new));
            if ($new !== $keys) {
                DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($new)]);
            }
        });
    }

    public function down(): void
    {
    }
};
