@extends('layouts.traveler')

@section('title', 'Profile and preferences')

@section('content')
    <div class="profile-page">
    <header class="profile-head">
        <h1>Your profile</h1>
    </header>

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice notice-error" role="alert">Please review the highlighted fields.</div>
    @endif

    @include('traveler.partials.trip-invitations')

    <form method="POST" action="{{ route('traveler.profile.update') }}" class="profile-form profile-simple">
        @csrf
        @method('PUT')

        <section class="profile-form-section">
            <h2>About you</h2>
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
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" data-original-email="{{ $user->email }}" autocomplete="email" maxlength="190" required>
                    @error('email')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field profile-wide" data-email-password @error('current_password') data-keep-open @enderror>
                    <label for="current_password">Current password</label>
                    <div class="password-field">
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" aria-describedby="email-security-help">
                        <button class="password-toggle" type="button" data-password-toggle="current_password" aria-controls="current_password" aria-label="Show current password" aria-pressed="false">Show</button>
                    </div>
                    <p class="field-hint" id="email-security-help">Needed to change your email address.</p>
                    @error('current_password')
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
                    <label for="nationality">Nationality</label>
                    <select id="nationality" name="nationality" required aria-describedby="nationality-help">
                        <option value="" disabled @selected(! old('nationality', $user->nationality))>Choose one</option>
                        @foreach (\App\Services\TravelPackages\VisitorType::OPTIONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('nationality', $user->nationality) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="field-hint" id="nationality-help">Sets which package rates you see.</p>
                    @error('nationality')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="preferred_currency">Preferred currency</label>
                    <select id="preferred_currency" name="preferred_currency" required aria-describedby="currency-help">
                        @foreach ($currencies as $code => $label)
                            <option value="{{ $code }}" @selected(is_string(old('preferred_currency', $user->preferred_currency)) && strtoupper(old('preferred_currency', $user->preferred_currency)) === $code)>{{ $code }} — {{ $label }}</option>
                        @endforeach
                    </select>                    @error('preferred_currency')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <section class="profile-form-section">
            <h2>How you like to travel</h2>
            <div class="profile-form-grid">
                <div class="form-field">
                    <label for="default_travel_pace">Travel pace</label>
                    @php
                        $travelPace = old('default_travel_pace', $preferences?->default_travel_pace ?? 'balanced');
                    @endphp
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
                    <label for="indoor_outdoor_preference">Indoors or outdoors</label>
                    @php
                        $indoorOutdoor = old('indoor_outdoor_preference', $preferences?->indoor_outdoor_preference ?? 'mixed');
                    @endphp
                    <select id="indoor_outdoor_preference" name="indoor_outdoor_preference" required>
                        <option value="mixed" @selected($indoorOutdoor === 'mixed')>A mix of both</option>
                        <option value="indoor" @selected($indoorOutdoor === 'indoor')>Mostly indoors</option>
                        <option value="outdoor" @selected($indoorOutdoor === 'outdoor')>Mostly outdoors</option>
                    </select>
                    @error('indoor_outdoor_preference')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="preferred_trek_difficulty">Trek difficulty</label>
                    @php
                        $trekDifficulty = old('preferred_trek_difficulty', $preferences?->preferred_trek_difficulty ?? '');
                    @endphp
                    <select id="preferred_trek_difficulty" name="preferred_trek_difficulty">
                        <option value="" @selected($trekDifficulty === '' || $trekDifficulty === null)>No preference</option>
                        <option value="easy" @selected($trekDifficulty === 'easy')>Easy: short days, low altitude</option>
                        <option value="moderate" @selected($trekDifficulty === 'moderate')>Moderate: 5–6 hour days</option>
                        <option value="hard" @selected($trekDifficulty === 'hard')>Hard: long days and high altitude</option>
                    </select>
                    <p class="field-hint">Easy leaves hard treks out of your plans.</p>
                    @error('preferred_trek_difficulty')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="default_transport_mode_id">Preferred transport <span class="optional-label">Optional</span></label>
                    <select id="default_transport_mode_id" name="default_transport_mode_id">
                        <option value="">No default transport</option>
                        @foreach ($transportModes as $mode)
                            <option value="{{ $mode->id }}" @selected(is_scalar(old('default_transport_mode_id', $preferences?->default_transport_mode_id)) && (string) old('default_transport_mode_id', $preferences?->default_transport_mode_id) === (string) $mode->id)>{{ $mode->name }}{{ $mode->has_reviewed_rate ? '' : ' (fare review needed)' }}</option>
                        @endforeach
                    </select>
                    @if ($transportModes->isEmpty())
                        <p class="field-hint">Transport choices will appear when curated data is available.</p>
                    @elseif ($preferences?->defaultTransportMode && ! $preferences->defaultTransportMode->isSupported())
                        <p class="field-hint">Your previous default is unavailable. Choose another option or save without a default.</p>
                    @endif
                    @error('default_transport_mode_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <section class="profile-form-section" aria-labelledby="interest-heading">
            <h2 id="interest-heading">What you enjoy</h2>            <x-interest-chips :tags="$interestTags" :selected="session()->hasOldInput() ? old('interest_tag_ids', []) : $selectedInterestIds" role="group" aria-labelledby="interest-heading" aria-describedby="interest-help" />
            @foreach ($errors->get('interest_tag_ids*') as $messages)
                @foreach ($messages as $message)
                    <p class="field-error">{{ $message }}</p>
                @endforeach
            @endforeach
        </section>

        <button class="button button-primary" type="submit">Save changes</button>
    </form>
    </div>
@endsection
