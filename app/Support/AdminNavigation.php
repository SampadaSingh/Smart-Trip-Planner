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
     * @return list<array{label: string, items: list<array{label: string, route: string, active: list<string>, references?: list<string>}>}>
     */
    public static function sections(): array
    {
        return [
            ['label' => 'Overview', 'items' => [
                ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard']],
            ]],
            ['label' => 'Platform management', 'items' => [
                ['label' => 'Users', 'route' => 'admin.users.index', 'active' => ['admin.users.*']],
                ['label' => 'Destinations', 'route' => 'admin.destinations.index', 'active' => ['admin.destinations.*']],
                ['label' => 'Places & Attractions', 'route' => 'admin.places.index', 'active' => [
                    'admin.places.*', 'admin.geographic.attractions.*', 'admin.geographic.sources.*',
                    'admin.geographic.reviews.*', 'admin.geographic.duplicates.*',
                ]],
                ['label' => 'Trekking Packages', 'route' => 'admin.trekking-packages.index', 'active' => ['admin.trekking-packages.*', 'treks.*']],
                ['label' => 'Transport & Pricing', 'route' => 'admin.transport-pricing.index', 'active' => ['admin.transport-pricing.*'], 'references' => ['transport-modes', 'transport-rates']],
            ]],
            ['label' => 'Data & operations', 'items' => [
                ['label' => 'Data Management', 'route' => 'admin.data-management.index', 'active' => [
                    'admin.data-management.*', 'admin.geographic.index', 'admin.geographic.quality.*', 'admin.geographic.imports.*',
                ]],
                ['label' => 'System Monitoring', 'route' => 'admin.system-monitoring.index', 'active' => ['admin.system-monitoring.*']],
            ]],
            ['label' => 'Insights', 'items' => [
                ['label' => 'Reports & Analytics', 'route' => 'admin.reports.index', 'active' => ['admin.reports.*']],
            ]],
            ['label' => 'Configuration', 'items' => [
                ['label' => 'Settings', 'route' => 'admin.settings.index', 'active' => ['admin.settings.*'], 'references' => ['categories', 'interests']],
            ]],
        ];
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
