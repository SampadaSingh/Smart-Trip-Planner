{{-- One labelled input with its hint and error. Password fields get a show/hide button. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'autofocus' => false])
@php
    $error = $errors->first($name);
    // After a failed submit, start at the first field that needs fixing.
    $focus = $errors->any() ? $errors->keys()[0] === $name : $autofocus;
    $describedBy = trim(($hint ? $name.'-hint ' : '').($error ? $name.'-error' : ''));
@endphp
<div class="form-field">
    <div class="auth-label">
        <label for="{{ $name }}">{{ $label }}</label>
        @if($hint)<p class="field-hint" id="{{ $name }}-hint">{{ $hint }}</p>@endif
    </div>
    <div @class(['password-field' => $type === 'password'])>
        <input {{ $attributes }} id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" required @if($focus) autofocus @endif
               @if($type === 'email') spellcheck="false" @endif
               @if($type !== 'password') value="{{ $value }}" @endif
               @if($error) aria-invalid="true" @endif
               @if($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        @if($type === 'password')
            <button class="password-toggle" type="button" data-password-toggle="{{ $name }}" aria-controls="{{ $name }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false">Show</button>
        @endif
    </div>
    @if($error)<p class="field-error" id="{{ $name }}-error">{{ $error }}</p>@endif
</div>
