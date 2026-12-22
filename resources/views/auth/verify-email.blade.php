<x-guest-layout title="Check your email" intro="We sent you a link to verify your email address. Open it to finish setting up your account.">
    @if(session('status') === 'verification-link-sent')<p class="notice notice-success" role="status">We sent a new link to the address you registered with.</p>@endif

    <form class="auth-form" method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="button button-primary" type="submit">Send the link again</button>
    </form>
    <form class="auth-switch" method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Log out</button>
    </form>
</x-guest-layout>
