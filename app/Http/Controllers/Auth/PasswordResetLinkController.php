<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestPasswordResetRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(RequestPasswordResetRequest $request): RedirectResponse
    {
        Password::sendResetLink($request->validated());

        return redirect()
            ->route('password.request')
            ->with('status', 'If an account exists for that address, password reset instructions will be sent.');
    }
}
