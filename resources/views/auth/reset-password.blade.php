@extends('layouts.guest')

@section('title', 'Choose a new password | Smart Itinerary Planner')

@section('content')
    <section class="auth-section">
        <div class="site-container">
            <div class="auth-panel">
                <p class="eyebrow">Secure your account</p>
                <h1>Choose a new password</h1>
                <p class="auth-intro">Use at least 8 characters. Your password is stored as a secure hash.</p>

                @if ($errors->any())
                    <div class="notice notice-error" role="alert">The reset link may be invalid or expired. Review the details below.</div>
                @endif

                <form method="POST" action="{{ route('password.update') }}" class="auth-form">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required>
                        @error('email')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="password">New password</label>
                        <div class="password-field">
                            <input id="password" name="password" type="password" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" data-password-toggle="password" aria-controls="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        @error('password')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="password_confirmation">Confirm new password</label>
                        <div class="password-field">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" data-password-toggle="password_confirmation" aria-controls="password_confirmation" aria-label="Show password confirmation" aria-pressed="false">Show</button>
                        </div>
                    </div>
                    <button class="button button-primary auth-submit" type="submit">Reset password</button>
                </form>
            </div>
        </div>
    </section>
@endsection
