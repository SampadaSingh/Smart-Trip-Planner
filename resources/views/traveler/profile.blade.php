@extends('layouts.traveler')

@section('title', 'Profile and preferences')

@section('content')
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Your account</p>
            <h1>Profile and preferences</h1>
            <p>Save a few defaults to make future trip planning easier.</p>
        </div>
    </section>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please review the highlighted fields.</div>
    @endif

    <form method="POST" action="{{ route('traveler.profile.update') }}" class="profile-form">
        @csrf
        @method('PUT')

        <section class="profile-form-section">
            <p class="eyebrow">Account details</p>
            <div class="profile-form-grid">
                <div class="form-field">
                    <label for="name">Full name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" autocomplete="name" maxlength="120" required>
                    @error('name')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="email" maxlength="190" required>
                    @error('email')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="phone">Phone <span class="optional-label">Optional</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" autocomplete="tel" maxlength="30">
                    @error('phone')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="preferred_currency">Preferred currency</label>
                    <input id="preferred_currency" name="preferred_currency" type="text" value="{{ old('preferred_currency', $user->preferred_currency ?? 'NPR') }}" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" autocomplete="off" required>
                    <p class="field-hint">Enter a 3-letter currency code, for example NPR.</p>
                    @error('preferred_currency')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <section class="profile-form-section">
            <p class="eyebrow">Default travel preferences</p>
            <div class="profile-form-grid">
                <div class="form-field">
                    <label for="default_travel_pace">Travel pace</label>
                    @php($travelPace = old('default_travel_pace', $preferences?->default_travel_pace ?? 'balanced'))
                    <select id="default_travel_pace" name="default_travel_pace" required>
                        <option value="relaxed" @selected($travelPace === 'relaxed')>Relaxed</option>
                        <option value="balanced" @selected($travelPace === 'balanced')>Balanced</option>
                        <option value="packed" @selected($travelPace === 'packed')>Packed</option>
                    </select>
                    @error('default_travel_pace')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="indoor_outdoor_preference">Indoor or outdoor preference</label>
                    @php($indoorOutdoor = old('indoor_outdoor_preference', $preferences?->indoor_outdoor_preference ?? 'mixed'))
                    <select id="indoor_outdoor_preference" name="indoor_outdoor_preference" required>
                        <option value="mixed" @selected($indoorOutdoor === 'mixed')>A mix of both</option>
                        <option value="indoor" @selected($indoorOutdoor === 'indoor')>Mostly indoors</option>
                        <option value="outdoor" @selected($indoorOutdoor === 'outdoor')>Mostly outdoors</option>
                    </select>
                    @error('indoor_outdoor_preference')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <button class="button button-primary" type="submit">Save profile and preferences</button>
    </form>
@endsection
