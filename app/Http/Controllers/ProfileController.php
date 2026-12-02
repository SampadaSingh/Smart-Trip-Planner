<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        Gate::authorize('view', $request->user());

        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, ProfileService $profiles): RedirectResponse
    {
        $user = $request->user();
        $profiles->update($user, $request->validated() + [
            'phone' => $user->phone,
            'preferred_currency' => $user->preferred_currency,
            'default_travel_pace' => $user->preferences?->default_travel_pace ?? 'balanced',
            'indoor_outdoor_preference' => $user->preferences?->indoor_outdoor_preference ?? 'mixed',
        ]);

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('update', $request->user());

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        DB::transaction(function () use ($user) {
            $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            // Delete owned trips before their itinerary versions' author.
            $locked->trips()->withTrashed()->forceDelete();
            $locked->delete();
        }, 3);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
