<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Http\Requests\Traveler\UpdateProfileRequest;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        Gate::authorize('view', $user);
        $user->load(['preferences.defaultTransportMode', 'defaultInterests']);

        return view('traveler.profile', [
            'user' => $user,
            'preferences' => $user->preferences,
            'currencies' => config('travel.currencies'),
            'transportModes' => TransportMode::supported()->withExists(['rates as has_reviewed_rate' => fn ($query) => $query->where('is_active', true)->whereNotNull('verified_at')])->orderBy('name')->orderBy('id')->get(),
            'interestTags' => InterestTag::where('is_active', true)->orderBy('name')->orderBy('id')->get(),
            'selectedInterestIds' => $user->defaultInterests->filter(fn ($tag) => $tag->pivot->weight > 0)->modelKeys(),
        ]);
    }

    public function update(UpdateProfileRequest $request, ProfileService $profiles): RedirectResponse
    {
        $profiles->update($request->user(), $request->validated());

        return redirect()
            ->route('traveler.profile')
            ->with('status', 'Your profile and travel preferences have been saved.');
    }
}
