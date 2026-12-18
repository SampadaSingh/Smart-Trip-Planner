@extends(auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler')

@section('title', 'Account security')

@section('content')
<div class="account-security-card">
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Your account</p>
            <h1>Change your password</h1>
            <p>Enter your current password, then choose a new one.</p>
        </div>
    </section>

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice notice-error" role="alert">Please review the highlighted fields.</div>
    @endif

    <form method="POST" action="{{ route('account.password.update') }}" class="profile-form account-password-form">
        @csrf
        @method('PUT')
        <section class="profile-form-section">
            @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
                <div class="form-field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <div class="password-field">
                        <input id="{{ $field }}" name="{{ $field }}" type="password" autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}" required @if ($field !== 'current_password') minlength="8" @endif @error($field) aria-invalid="true" @enderror @if($field === 'password') aria-describedby="new-password-help" @endif>
                        <button class="password-toggle" type="button" data-password-toggle="{{ $field }}" aria-controls="{{ $field }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false">Show</button>
                    </div>
                    @if($field === 'password')<p class="field-hint" id="new-password-help">Use at least 8 characters.</p>@endif
                    @error($field)
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </section>
        <p class="field-hint">Updating your password will sign out your other sessions.</p>
        <div class="account-password-actions">
            <button class="button button-primary" type="submit">Update password</button>
            <a class="text-link" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.profile') }}">Cancel</a>
        </div>
    </form>
</div>
@endsection
