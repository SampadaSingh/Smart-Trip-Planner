<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\AccountSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        Gate::authorize('updatePassword', $request->user());

        return view('auth.change-password');
    }

    public function update(UpdatePasswordRequest $request, AccountSecurityService $security): RedirectResponse
    {
        $data = $request->validated();
        $user = $security->changePassword($request->user(), $data['current_password'], $data['password'], $request->session()->getId());
        Auth::guard('web')->setUser($user);
        $request->session()->regenerate(true);

        return redirect()->route('account.password.edit')->with('status', 'Your password has been changed. Other signed-in sessions have been invalidated.');
    }
}
