<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\AccountSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        Gate::authorize('updatePassword', $request->user());

        return view('auth.change-password');
    }

    public function accountUpdate(UpdatePasswordRequest $request, AccountSecurityService $security): RedirectResponse
    {
        $this->changePassword($request, $request->validated(), $security);

        return redirect()->route('account.password.edit')->with('status', 'Your password has been changed. Other signed-in sessions have been invalidated.');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request, AccountSecurityService $security): RedirectResponse
    {
        Gate::authorize('updatePassword', $request->user());
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed', 'different:current_password'],
        ]);

        $this->changePassword($request, $validated, $security);

        return back()->with('status', 'password-updated');
    }

    private function changePassword(Request $request, array $data, AccountSecurityService $security): void
    {
        $user = $security->changePassword($request->user(), $data['current_password'], $data['password'], $request->session()->getId());
        Auth::guard('web')->setUser($user);
        $request->session()->regenerate(true);
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));
    }
}
