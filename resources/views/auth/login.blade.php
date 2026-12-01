@extends('layouts.guest')

@section('title', 'Log in | Smart Itinerary Planner')

@section('content')
    <section class="auth-section">
        <div class="site-container">
            <div class="auth-panel">
                <p class="eyebrow">Welcome back</p>
                <h1>Log in to your account</h1>
                <p class="auth-intro">Continue planning your next trip.</p>

                @if (session('status'))
                    <div class="notice notice-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="notice notice-error" role="alert">Please check the highlighted fields and try again.</div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="auth-form">
                    @csrf
                    <div class="form-field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus aria-describedby="@error('email') email-error @enderror">
                        @error('email')
                            <p class="field-error" id="email-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="password">Password</label>
                        <div class="password-field">
                            <input id="password" name="password" type="password" autocomplete="current-password" required>
                            <button class="password-toggle" type="button" data-password-toggle="password" aria-controls="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        @error('password')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <label class="checkbox-field" for="remember">
                        <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))>
                        <span>Remember this device</span>
                    </label>
                    <button class="button button-primary auth-submit" type="submit">Log in</button>
                </form>
                <p class="auth-switch">New to Smart Itinerary Planner? <a href="{{ route('register') }}">Create an account</a></p>
                <p class="auth-note"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
            </div>
        </div>
    </section>
@endsection
