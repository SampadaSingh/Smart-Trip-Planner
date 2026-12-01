@extends('layouts.guest')

@section('title', 'Reset your password | Smart Itinerary Planner')

@section('content')
    <section class="auth-section">
        <div class="container site-container">
            <div class="auth-panel">
                <p class="eyebrow">Account help</p>
                <h1>Reset your password</h1>
                <p class="auth-intro">If an account exists for the email address, we’ll send password reset instructions.</p>

                @if (session('status'))
                    <div class="alert alert-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">Please check the email address and try again.</div>
                @endif

                <form method="POST" action="{{ route('password.email') }}" class="auth-form">
                    @csrf
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
                        @error('email')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <button class="button button-primary auth-submit" type="submit">Send reset instructions</button>
                </form>
                <p class="auth-switch"><a href="{{ route('login') }}">Return to log in</a></p>
            </div>
        </div>
    </section>
@endsection
