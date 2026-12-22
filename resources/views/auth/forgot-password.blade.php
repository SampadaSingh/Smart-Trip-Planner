<x-guest-layout title="Reset your password" intro="Enter your email address and we'll send you a link to choose a new password.">
    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif

    <form class="auth-form" method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-auth.field name="email" label="Email" type="email" :value="old('email')" autocomplete="username" autofocus />
        <button class="button button-primary" type="submit">Send reset instructions</button>
    </form>

    <p class="auth-switch"><a href="{{ route('login') }}">Back to log in</a></p>
</x-guest-layout>
