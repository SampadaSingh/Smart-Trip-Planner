<x-guest-layout title="Welcome back" intro="Log in to pick up your trip where you left it.">
    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif

    <form class="auth-form" method="POST" action="{{ route('login') }}">
        @csrf
        <x-auth.field name="email" label="Email" type="email" :value="old('email')" autocomplete="username" autofocus />
        <x-auth.field name="password" label="Password" type="password" autocomplete="current-password" />
        <div class="auth-row">
            <label class="checkbox-field" for="remember_me">
                <input id="remember_me" type="checkbox" name="remember">
                <span>Remember me</span>
            </label>
            <a href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <button class="button button-primary" type="submit">Log in</button>
    </form>

    <p class="auth-switch">New here? <a href="{{ route('register') }}">Create an account</a></p>
</x-guest-layout>
