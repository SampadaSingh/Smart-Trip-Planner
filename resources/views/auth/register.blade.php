<x-guest-layout title="Create your account" intro="Register your account to save your plans.">
    <form class="auth-form auth-form--signup" method="POST" action="{{ route('register') }}">
        @csrf
        <x-auth.field name="name" label="Name" :value="old('name')" autocomplete="name" maxlength="120" autofocus />
        <x-auth.field name="email" label="Email" type="email" :value="old('email')" autocomplete="username" maxlength="190" />
        <x-auth.field name="password" label="Password" type="password" autocomplete="new-password" minlength="8" hint="Use at least 8 characters." />
        <x-auth.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" minlength="8" />
        <button class="button button-primary" type="submit">Create account</button>
    </form>

    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
</x-guest-layout>
