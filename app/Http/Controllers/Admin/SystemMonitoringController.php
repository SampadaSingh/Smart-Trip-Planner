<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SystemStatusService;
use Illuminate\Foundation\Application;
use Illuminate\View\View;

class SystemMonitoringController extends Controller
{
    public function index(SystemStatusService $status): View
    {
        return view('admin.system.index', [
            'database' => $status->database(),
            'migrations' => $status->migrations(),
            'queue' => $status->queue(),
            'failedJobs' => $status->failedJobs(),
            'cache' => $status->cache(),
            'storage' => $status->storage(),
            'providers' => $status->providers(),
            'runtime' => [
                ['label' => 'Environment', 'value' => app()->environment()],
                ['label' => 'Debug mode', 'value' => config('app.debug') ? 'On' : 'Off'],
                ['label' => 'PHP', 'value' => PHP_VERSION],
                ['label' => 'Laravel', 'value' => Application::VERSION],
                ['label' => 'Session driver', 'value' => (string) config('session.driver')],
            ],
        ]);
    }
}
