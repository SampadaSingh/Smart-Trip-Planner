@extends('layouts.guest')

@section('title', 'Create an account | Smart Itinerary Planner')

@section('content')
    <section class="auth-section">
        <div class="site-container">
            <div class="auth-panel">
                <p class="eyebrow">Start planning thoughtfully</p>
                <h1>Create your traveler account</h1>
                <p class="auth-intro">Save your planning work and shape trips around what matters to you.</p>

                @if ($errors->any())
                    <div class="notice notice-error" role="alert">Please review the highlighted fields and try again.</div>
                @endif

                <form method="POST" action="{{ route('register.store') }}" class="auth-form">
                    @csrf
                    <div class="form-field">
                        <label for="name">Full name</label>
                        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" maxlength="120" required autofocus>
                        @error('name')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" maxlength="190" required>
                        @error('email')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="password">Password</label>
                        <div class="password-field">
                            <input id="password" name="password" type="password" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" data-password-toggle="password" aria-controls="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        <p class="field-hint">Use at least 8 characters.</p>
                        @error('password')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="password_confirmation">Confirm password</label>
                        <div class="password-field">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" data-password-toggle="password_confirmation" aria-controls="password_confirmation" aria-label="Show password confirmation" aria-pressed="false">Show</button>
                        </div>
                    </div>
                    <label class="checkbox-field checkbox-terms" for="terms">
                        <input id="terms" name="terms" type="checkbox" value="1" @checked(old('terms')) required>
                        <span>I understand that routes and costs are estimates and this application does not provide bookings or payments. Read the <a href="{{ route('privacy') }}">privacy and terms notice</a>.</span>
                    </label>
                    @error('terms')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                    <button class="button button-primary auth-submit" type="submit">Create account</button>
                </form>
                <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
            </div>
        </div>
    </section>
@endsection
