<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->load('preferences');

        return view('traveler.profile', [
            'user' => $user,
            'preferences' => $user->preferences,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'preferred_currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'default_travel_pace' => ['required', Rule::in(['relaxed', 'balanced', 'packed'])],
            'indoor_outdoor_preference' => ['required', Rule::in(['indoor', 'outdoor', 'mixed'])],
        ]);

        $currency = strtoupper($validated['preferred_currency']);

        DB::transaction(function () use ($user, $validated, $currency): void {
            $user->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'preferred_currency' => $currency,
            ])->save();

            $user->preferences()->updateOrCreate([], [
                'default_travel_pace' => $validated['default_travel_pace'],
                'default_currency' => $currency,
                'indoor_outdoor_preference' => $validated['indoor_outdoor_preference'],
            ]);
        });

        return redirect()
            ->route('traveler.profile')
            ->with('status', 'Your profile and travel preferences have been saved.');
    }
}
