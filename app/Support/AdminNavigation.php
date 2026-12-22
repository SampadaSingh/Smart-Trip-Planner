<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Single source of truth for the administrator sidebar. Each item lists the
 * route patterns that mark it current, including the older geographic tools
 * that now live under one of these sections.
 */
class AdminNavigation
{
    /**
     * @return list<array{label: string, items: list<array{label: string, icon: string, route: string, active: list<string>, references?: list<string>}>}>
     */
    public static function sections(): array
    {
        return [
            ['label' => 'Overview', 'items' => [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard']],
            ]],
            ['label' => 'Platform management', 'items' => [
                ['label' => 'Users', 'icon' => 'users', 'route' => 'admin.users.index', 'active' => ['admin.users.*']],
                ['label' => 'Destinations', 'icon' => 'map-pin', 'route' => 'admin.destinations.index', 'active' => ['admin.destinations.*']],
                ['label' => 'Places & Attractions', 'icon' => 'landmark', 'route' => 'admin.places.index', 'active' => [
                    'admin.places.*', 'admin.geographic.attractions.*', 'admin.geographic.sources.*',
                    'admin.geographic.reviews.*', 'admin.geographic.duplicates.*',
                ]],
                ['label' => 'Trekking Packages', 'icon' => 'mountain', 'route' => 'admin.trekking-packages.index', 'active' => ['admin.trekking-packages.*', 'treks.*']],
                ['label' => 'Travel Packages', 'icon' => 'route', 'route' => 'admin.travel-packages.index', 'active' => ['admin.travel-packages.*', 'packages.*']],
                ['label' => 'Transport & Pricing', 'icon' => 'bus', 'route' => 'admin.transport-pricing.index', 'active' => ['admin.transport-pricing.*'], 'references' => ['transport-modes', 'transport-rates']],
            ]],
            ['label' => 'Data & operations', 'items' => [
                ['label' => 'Data Management', 'icon' => 'database', 'route' => 'admin.data-management.index', 'active' => [
                    'admin.data-management.*', 'admin.geographic.index', 'admin.geographic.quality.*', 'admin.geographic.imports.*',
                ]],
                ['label' => 'System Monitoring', 'icon' => 'activity', 'route' => 'admin.system-monitoring.index', 'active' => ['admin.system-monitoring.*']],
            ]],
            ['label' => 'Insights', 'items' => [
                ['label' => 'Reports & Analytics', 'icon' => 'chart', 'route' => 'admin.reports.index', 'active' => ['admin.reports.*']],
            ]],
            ['label' => 'Configuration', 'items' => [
                ['label' => 'Settings', 'icon' => 'settings', 'route' => 'admin.settings.index', 'active' => ['admin.settings.*'], 'references' => ['categories', 'interests']],
            ]],
        ];
    }

    /** Label of the current section, used for the top bar breadcrumb. */
    public static function current(Request $request): ?string
    {
        foreach (self::sections() as $section) {
            foreach ($section['items'] as $item) {
                if (self::isActive($item, $request)) {
                    return $item['label'];
                }
            }
        }

        return null;
    }

    public static function isActive(array $item, Request $request): bool
    {
        if ($request->routeIs(...$item['active'])) {
            return true;
        }

        return isset($item['references'])
            && $request->routeIs('admin.geographic.references.*')
            && in_array($request->route('kind'), $item['references'], true);
    }
}
