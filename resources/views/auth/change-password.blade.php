@extends(auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler')

@section('title', 'Account security')

@section('content')
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Your account</p>
            <h1>Change your password</h1>
            <p>Confirm your current password and choose a new one with at least 8 characters. Other signed-in sessions will be invalidated.</p>
        </div>
    </section>

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice notice-error" role="alert">Please review the highlighted fields.</div>
    @endif

    <form method="POST" action="{{ route('account.password.update') }}" class="profile-form">
        @csrf
        @method('PUT')
        <section class="profile-form-section">
            @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
                <div class="form-field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <div class="password-field">
                        <input id="{{ $field }}" name="{{ $field }}" type="password" autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}" required @if ($field !== 'current_password') minlength="8" @endif>
                        <button class="password-toggle" type="button" data-password-toggle="{{ $field }}" aria-controls="{{ $field }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false">Show</button>
                    </div>
                    @error($field)
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </section>
        <button class="button button-primary" type="submit">Update password</button>
    </form>
@endsection
