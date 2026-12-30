<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Settings → Profile API: which parts of the employee profile the mobile app gets, and which of those it may change.
 * Only exceptions are stored, so a field added later is shown until somebody switches it off.
 *
 * Ids are field keys, plus "certificates", "items" and "history" for the lists.
 */
class AppProfileFields
{
    public const KEY = 'profile_app_fields';

    /** @return array{hidden: list<string>, locked: list<string>, sections: list<string>} */
    protected static function stored(): array
    {
        $data = json_decode((string) Setting::get(self::KEY), true);

        return array_map(fn ($k) => array_values((array) ($data[$k] ?? [])), ['hidden' => 'hidden', 'locked' => 'locked', 'sections' => 'sections']);
    }

    /** @return list<string> ids the app never gets */
    public static function hidden(): array
    {
        return self::stored()['hidden'];
    }

    /** @return list<string> ids the app only shows */
    public static function locked(): array
    {
        return self::stored()['locked'];
    }

    /** @return list<string> sections that were switched off as a whole; a field added to one later stays hidden too */
    public static function hiddenSections(): array
    {
        return self::stored()['sections'];
    }

    /**
     * @param  array<string, list<string>>  $catalog  section key => ids that were on the page
     * @param  list<string>  $show
     * @param  list<string>  $edit
     */
    public static function save(array $catalog, array $show, array $edit): void
    {
        $all = array_merge(...array_values($catalog));

        Setting::put(self::KEY, json_encode([
            'hidden' => array_values(array_diff($all, $show)),
            'locked' => array_values(array_diff($all, $edit)),
            'sections' => array_keys(array_filter($catalog, fn ($ids) => $ids && ! array_intersect($ids, $show))),
        ]));
    }
}
