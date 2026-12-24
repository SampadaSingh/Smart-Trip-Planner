<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Where a visitor lands after logging in or registering. */
class PostLoginRedirect
{
    /** Travelers return to the traveler page they asked for (such as a trip started on the home page). */
    public static function for(Request $request, User $user): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended');
        if ($user->hasRole('admin')) {
            return redirect()->route('admin.dashboard');
        }

        return is_string($intended) && str_starts_with($intended, url('/app').'/')
            ? redirect()->to($intended)
            : redirect()->route('traveler.dashboard');
    }
}
