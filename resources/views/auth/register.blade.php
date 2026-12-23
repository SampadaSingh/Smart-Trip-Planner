<x-guest-layout title="Create your account" intro="Register your account to save your plans.">
    <form class="auth-form auth-form--signup" method="POST" action="{{ route('register') }}">
        @csrf
        <x-auth.field name="name" label="Name" :value="old('name')" autocomplete="name" maxlength="120" autofocus />
        <x-auth.field name="email" label="Email" type="email" :value="old('email')" autocomplete="username" maxlength="190" />
        <div class="form-field">
            <div class="auth-label">
                <label for="nationality">Nationality</label>
                <p class="field-hint" id="nationality-hint">Sets which package rates you see.</p>
            </div>
            <select id="nationality" name="nationality" required aria-describedby="nationality-hint">
                <option value="">Choose one</option>
                @foreach(\App\Services\TravelPackages\VisitorType::OPTIONS as $value => $label)<option value="{{ $value }}" @selected(old('nationality') === $value)>{{ $label }}</option>@endforeach
            </select>
            @error('nationality')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-auth.field name="password" label="Password" type="password" autocomplete="new-password" minlength="8" hint="Use at least 8 characters." />
        <x-auth.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" minlength="8" />
        <button class="button button-primary" type="submit">Create account</button>
    </form>

    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
</x-guest-layout>
