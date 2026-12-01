<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'userCount' => User::count(),
            'travelerCount' => User::where('role', 'traveler')
                ->where('is_active', true)
                ->count(),
            'tripCount' => Trip::count(),
        ]);
    }
}
