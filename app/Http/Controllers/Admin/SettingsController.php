<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttractionCategory;
use App\Models\InterestTag;
use Illuminate\View\View;

/**
 * Read-only view of non-secret configuration (config files and the environment;
 * no secret is rendered). The database-backed planning references listed below
 * are the editable settings and open in modals using the existing reference editor.
 */
class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'categories' => AttractionCategory::withCount('attractions')->orderBy('name')->get(['id', 'name', 'slug', 'is_active']),
            'interests' => InterestTag::orderBy('name')->get(['id', 'name', 'slug', 'is_active']),
            'groups' => [
                'Application' => [
                    'Name' => config('app.name'),
                    'URL' => config('app.url'),
                    'Environment' => app()->environment(),
                    'Timezone' => config('app.timezone'),
                    'Locale' => config('app.locale'),
                    'Debug mode' => config('app.debug') ? 'On' : 'Off',
                ],
                'Sessions & security' => [
                    'Session driver' => config('session.driver'),
                    'Session lifetime' => config('session.lifetime').' minutes',
                    'Secure cookies' => config('session.secure') ? 'On' : 'Off',
                    'Password confirmation timeout' => ((int) config('auth.password_timeout', 10800) / 60).' minutes',
                    'Application key' => filled(config('app.key')) ? 'Configured (hidden)' : 'Not configured',
                ],
                'Infrastructure' => [
                    'Database driver' => config('database.connections.'.config('database.default').'.driver'),
                    'Queue connection' => config('queue.default'),
                    'Cache store' => config('cache.default'),
                    'Filesystem disk' => config('filesystems.default'),
                    'Mail transport' => config('mail.default'),
                ],
                'Planning & maps' => [
                    'Geocoder / router' => config('geographic.drivers.geocoder').' / '.config('geographic.drivers.router'),
                    'Routing profiles (OSRM)' => implode(', ', config('geographic.osrm.profiles', [])),
                    'Preview profiles' => implode(', ', config('geographic.preview_profiles', [])),
                    'Max route points' => config('geographic.max_route_points'),
                    'Max matrix points' => config('geographic.max_matrix_points'),
                    'Map marker limit' => config('geographic.marker_limit'),
                    'Search page size' => config('geographic.page_size'),
                    'MapTiler API key' => filled(config('geographic.tiles.api_key')) ? 'Configured (hidden)' : 'Not configured',
                ],
            ],
        ]);
    }
}
