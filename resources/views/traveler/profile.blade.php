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
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice notice-error" role="alert">Please review the highlighted fields.</div>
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
                    </select>
                    <p class="field-hint" id="currency-help">Your default denomination. Currency conversion is not provided.</p>
                    @error('preferred_currency')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-field">
                    <label for="current_password">Current password <span class="optional-label">Required for email changes</span></label>
                    <div class="password-field">
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" aria-describedby="email-security-help">
                        <button class="password-toggle" type="button" data-password-toggle="current_password" aria-controls="current_password" aria-label="Show current password" aria-pressed="false">Show</button>
                    </div>
                    <p class="field-hint" id="email-security-help">Leave blank unless you are changing your email address.</p>
                    @error('current_password')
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
                    <label for="indoor_outdoor_preference">Indoor or outdoor preference</label>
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
                    <label for="preferred_trek_difficulty">Trek difficulty you are comfortable with</label>
                    @php
                        $trekDifficulty = old('preferred_trek_difficulty', $preferences?->preferred_trek_difficulty ?? '');
                    @endphp
                    <select id="preferred_trek_difficulty" name="preferred_trek_difficulty">
                        <option value="" @selected($trekDifficulty === '' || $trekDifficulty === null)>No preference</option>
                        <option value="easy" @selected($trekDifficulty === 'easy')>Easy: short days, low altitude</option>
                        <option value="moderate" @selected($trekDifficulty === 'moderate')>Moderate: 5–6 hour days</option>
                        <option value="hard" @selected($trekDifficulty === 'hard')>Hard: long days and high altitude</option>
                    </select>
                    <p class="field-hint">Used for trek recommendations. A trek graded hard is not planned when you choose easy.</p>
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
            <h2 id="interest-heading">Default travel interests</h2>
            <p class="field-hint" id="interest-help">Set importance from 0 to 1. Leave a weight blank to leave that interest unselected. Trip-specific choices can override these defaults later.</p>
            <input type="hidden" name="interests_present" value="1">
            @php
                $oldInterests = old('interests', []);
                $submittedInterests = collect(is_array($oldInterests) ? $oldInterests : [])->filter(fn ($row) => is_array($row) && isset($row['tag_id']) && is_scalar($row['tag_id']))->keyBy('tag_id');
            @endphp
            <div class="profile-form-grid">
                @forelse ($interestTags as $tag)
                    @php
                        $weight = session()->hasOldInput('interests')
                            ? data_get($submittedInterests->get($tag->id), 'weight', '')
                            : $interestWeights->get($tag->id, '');
                    @endphp
                    <div class="form-field">
                        <label for="interest-{{ $tag->id }}">{{ $tag->name }}</label>
                        <input type="hidden" name="interests[{{ $tag->id }}][tag_id]" value="{{ $tag->id }}">
                        <input id="interest-{{ $tag->id }}" type="number" name="interests[{{ $tag->id }}][weight]" value="{{ is_scalar($weight) ? $weight : '' }}" min="0" max="1" step="0.0001" placeholder="Not selected" aria-describedby="interest-help">
                    </div>
                @empty
                    <p class="field-hint">No interests are available yet. Choices will appear when curated interests are added.</p>
                @endforelse
            </div>
            @foreach ($errors->get('interests*') as $messages)
                @foreach ($messages as $message)
                    <p class="field-error">{{ $message }}</p>
                @endforeach
            @endforeach
        </section>

        <button class="button button-primary" type="submit">Save profile and preferences</button>
    </form>
    <p class="auth-note"><a href="{{ route('account.password.edit') }}">Change your password</a></p>
@endsection
