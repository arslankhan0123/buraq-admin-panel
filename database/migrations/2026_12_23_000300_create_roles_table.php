<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();   // what users.role holds
            $table->string('name', 80)->unique();
            $table->string('description')->nullable();
            $table->json('permissions')->nullable(); // list of "<module>.<action>"; null for the master admin
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        // The only role every install starts with.
        DB::table('roles')->insert([
            'slug' => 'master_admin', 'name' => 'Master admin', 'description' => 'Full access to everything. Cannot be changed or deleted.',
            'permissions' => null, 'is_system' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Installs that already have admin / manager / staff users: keep their access exactly as it was
        // by turning each (role, permissions) combination in use into a role. A fresh install gets none of this.
        if (Schema::hasColumn('users', 'permissions')) {
            $labels = ['admin' => 'Admin', 'manager' => 'Manager', 'staff' => 'Staff'];
            $valid = User::allPermissions();
            $made = []; // "<old role>|<permissions json>" => new slug

            foreach (DB::table('users')->where('role', '!=', 'master_admin')->orderBy('id')->get(['id', 'role', 'permissions']) as $u) {
                $keys = $u->role === 'admin' ? $valid : array_values(array_intersect($valid, (array) json_decode($u->permissions ?? '[]', true)));
                $signature = $u->role.'|'.json_encode($keys);

                if (! isset($made[$signature])) {
                    $n = count(array_filter(array_keys($made), fn ($s) => str_starts_with($s, $u->role.'|'))) + 1;
                    $slug = $n === 1 ? $u->role : "{$u->role}_{$n}";
                    $name = ($labels[$u->role] ?? ucfirst(str_replace('_', ' ', $u->role))).($n === 1 ? '' : " {$n}");

                    DB::table('roles')->insert([
                        'slug' => $slug, 'name' => $name, 'description' => 'Created from the previous setup.',
                        'permissions' => json_encode($keys), 'is_system' => false, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $made[$signature] = $slug;
                }

                DB::table('users')->where('id', $u->id)->update(['role' => $made[$signature]]);
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('permissions');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('status');
        });

        Schema::dropIfExists('roles');
    }
};
