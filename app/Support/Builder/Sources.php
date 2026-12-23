<?php

namespace App\Support\Builder;

use App\Models\Company;
use App\Models\Site;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The existing modules that dropdowns and reports can read from.
 *
 * Dropdown options are read from the database every time a form is shown,
 * so a user (or company, or site) added tomorrow appears automatically.
 * To make another module available, add it to definitions().
 */
class Sources
{
    public const OPERATORS = [
        'eq' => 'equals',
        'like' => 'contains',
        'gte' => 'is at least / on or after',
        'lte' => 'is at most / on or before',
        'gt' => 'is greater than',
        'lt' => 'is less than',
    ];

    /** Operators that make sense for each column type. */
    public const TYPE_OPERATORS = [
        'text' => ['like', 'eq'],
        'number' => ['eq', 'gte', 'lte', 'gt', 'lt'],
        'date' => ['gte', 'lte', 'eq'],
        'datetime' => ['gte', 'lte', 'eq'],
        'enum' => ['eq'],
        'relation' => ['eq'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        $status = ['active' => 'Active', 'inactive' => 'Inactive'];

        return [
            'users' => [
                'label' => 'Users',
                'model' => User::class,
                'option_label' => fn ($m) => $m->name,
                'option_select' => ['id', 'name', 'status'],
                'columns' => [
                    'id' => ['label' => 'ID', 'type' => 'number'],
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'email' => ['label' => 'Email', 'type' => 'text'],
                    'phone' => ['label' => 'Phone', 'type' => 'text'],
                    'role' => ['label' => 'Role', 'type' => 'enum', 'options' => collect(Role::options())->except(Role::MASTER)->all()],
                    'status' => ['label' => 'Status', 'type' => 'enum', 'options' => $status],
                    'last_login_at' => ['label' => 'Last login', 'type' => 'datetime'],
                    'created_at' => ['label' => 'Created', 'type' => 'datetime'],
                ],
            ],
            'companies' => [
                'label' => 'Companies',
                'model' => Company::class,
                'option_label' => fn ($m) => $m->name,
                'option_select' => ['id', 'name', 'status'],
                'columns' => [
                    'id' => ['label' => 'ID', 'type' => 'number'],
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'email' => ['label' => 'Email', 'type' => 'text'],
                    'phone' => ['label' => 'Phone', 'type' => 'text'],
                    'registration_no' => ['label' => 'Registration no.', 'type' => 'text'],
                    'city' => ['label' => 'City', 'type' => 'text'],
                    'country' => ['label' => 'Country', 'type' => 'text'],
                    'status' => ['label' => 'Status', 'type' => 'enum', 'options' => $status],
                    'created_at' => ['label' => 'Created', 'type' => 'datetime'],
                ],
            ],
            'sites' => [
                'label' => 'Sites',
                'model' => Site::class,
                'option_label' => fn ($m) => $m->name,
                'option_select' => ['id', 'name', 'status'],
                'columns' => [
                    'id' => ['label' => 'ID', 'type' => 'number'],
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'code' => ['label' => 'Code', 'type' => 'text'],
                    'company_id' => ['label' => 'Company', 'type' => 'relation', 'source' => 'companies'],
                    'address' => ['label' => 'Address', 'type' => 'text'],
                    'city' => ['label' => 'City', 'type' => 'text'],
                    'contact_person' => ['label' => 'Contact person', 'type' => 'text'],
                    'contact_phone' => ['label' => 'Contact phone', 'type' => 'text'],
                    'status' => ['label' => 'Status', 'type' => 'enum', 'options' => $status],
                    'created_at' => ['label' => 'Created', 'type' => 'datetime'],
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && isset(self::definitions()[$key]);
    }

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        return self::definitions()[$key];
    }

    /** @return array<string, array<string, mixed>> */
    public static function columns(string $key): array
    {
        return self::get($key)['columns'];
    }

    public static function query(string $key): Builder
    {
        $query = (self::get($key)['model'])::query();

        // Master admins are never offered in dropdowns or shown in report results.
        if ($key === 'users') {
            $query->where('role', '!=', User::ROLE_MASTER);
        }

        return $query;
    }

    /**
     * Live list of "value => label" for a dropdown, read from the database right now.
     *
     * @return array<int, string>
     */
    public static function options(string $key, bool $onlyActive = true): array
    {
        $def = self::get($key);
        $query = self::query($key)->orderBy('name');

        if ($onlyActive) {
            $query->where('status', 'active');
        }

        return $query->get($def['option_select'])
            ->mapWithKeys(fn ($m) => [$m->id => (string) $def['option_label']($m)])
            ->all();
    }

    /** Modules that have a place (address) and can fill a "location" input. */
    public const LOCATION_SOURCES = ['companies', 'sites'];

    /**
     * The location text of records, e.g. "Street 5, Lahore, Pakistan", keyed by id.
     *
     * @param  iterable<int|string>  $ids
     * @return array<int, string>
     */
    public static function locations(string $key, iterable $ids): array
    {
        if (! in_array($key, self::LOCATION_SOURCES, true)) {
            return [];
        }

        return self::query($key)->whereIn('id', collect($ids)->all())->get()
            ->mapWithKeys(fn ($m) => [$m->id => collect([$m->address, $m->city, $key === 'companies' ? $m->country : null])->filter()->implode(', ')])
            ->filter()->all();
    }

    /** What the builder page needs to know about the sources (JSON for its JavaScript). */
    public static function catalog(): array
    {
        $out = [];
        foreach (self::definitions() as $key => $def) {
            $out[$key] = [
                'label' => $def['label'],
                'columns' => collect($def['columns'])->map(fn ($c) => [
                    'label' => $c['label'],
                    'type' => $c['type'],
                    'source' => $c['source'] ?? null,
                    'operators' => self::TYPE_OPERATORS[$c['type']],
                ])->all(),
            ];
        }

        return $out;
    }
}
