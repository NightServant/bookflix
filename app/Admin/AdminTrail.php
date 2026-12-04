<?php

namespace App\Admin;

use Illuminate\Support\Str;

/**
 * The breadcrumb trail of an admin page (Task 6.4, P6-R17), from `bookflix.admin_navigation`. The sidebar and the link tabs already say
 * where a top-level page is, and such a page has no way back (A6), so only a page that sits under a tab (a record's edit page, a model
 * comparison) gets a trail: the tab, to its own page, then this page. Anything else, admin or not, gets none.
 */
final class AdminTrail
{
    /**
     * @return list<array{0: string, 1: ?string}>
     */
    public static function for(?string $routeName, ?string $pageTitle = null): array
    {
        if ($routeName === null) {
            return [];
        }

        /** @var list<array{label: string, route: string, active: list<string>, tabs?: list<array{label: string, route: string, active: list<string>}>}> $navigation */
        $navigation = (array) config('bookflix.admin_navigation', []);

        foreach ($navigation as $item) {
            foreach ($item['tabs'] ?? [] as $tab) {
                if ($tab['route'] === $routeName || ! Str::is($tab['active'], $routeName)) {
                    continue;
                }

                return [[__($tab['label']), route($tab['route'])], [filled($pageTitle) ? $pageTitle : __($tab['label']), null]];
            }
        }

        return [];
    }
}
