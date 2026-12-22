<x-guest-layout title="Choose a new password">
    <form class="auth-form" method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-auth.field name="email" label="Email" type="email" :value="old('email', $request->email)" autocomplete="username" />
        <x-auth.field name="password" label="New password" type="password" autocomplete="new-password" minlength="8" hint="Use at least 8 characters." autofocus />
        <x-auth.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" minlength="8" />
        <button class="button button-primary" type="submit">Save new password</button>
    </form>
</x-guest-layout>
