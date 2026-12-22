<x-guest-layout title="Create your account" intro="It's free, and your trips are saved as you plan.">
    <form class="auth-form" method="POST" action="{{ route('register') }}">
        @csrf
        <x-auth.field name="name" label="Name" :value="old('name')" autocomplete="name" maxlength="120" autofocus />
        <x-auth.field name="email" label="Email" type="email" :value="old('email')" autocomplete="username" maxlength="190" />
        <x-auth.field name="password" label="Password" type="password" autocomplete="new-password" minlength="8" hint="Use at least 8 characters." />
        <x-auth.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" minlength="8" />
        <div>
            <label for="terms" class="checkbox-field checkbox-terms">
                <input id="terms" name="terms" type="checkbox" value="1" required @checked(old('terms')) @error('terms') aria-invalid="true" aria-describedby="terms-error" @enderror>
                <span>I agree to the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">privacy policy and terms</a>.</span>
            </label>
            @error('terms')<p class="field-error" id="terms-error">{{ $message }}</p>@enderror
        </div>
        <button class="button button-primary" type="submit">Create account</button>
    </form>

    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
</x-guest-layout>
