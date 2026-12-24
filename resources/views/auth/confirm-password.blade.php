<x-guest-layout title="Confirm your password" intro="This page is protected. Enter your password to continue.">
    <form class="auth-form" method="POST" action="{{ route('password.confirm') }}">
        @csrf
        <x-auth.field name="password" label="Password" type="password" autocomplete="current-password" autofocus />
        <button class="button button-primary" type="submit">Continue</button>
    </form>
</x-guest-layout>
