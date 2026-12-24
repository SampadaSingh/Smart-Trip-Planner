@props(['title', 'description' => null])
{{-- Page title row plus the one-time success toast for actions completed on this page. --}}
<header {{ $attributes->class('admin-page-header') }}>
    <div>
        <h1>{{ $title }}</h1>
        @if ($description)<p>{{ $description }}</p>@endif
    </div>
    @if (trim($slot) !== '')
        <div class="admin-actions">{{ $slot }}</div>
    @endif
</header>
@if (session('status'))
    <div class="admin-toast" role="status" data-admin-toast>
        <x-admin.icon name="check" size="18" />
        <span>{{ session('status') }}</span>
        <button type="button" class="admin-icon-button" data-toast-close aria-label="Dismiss message"><x-admin.icon name="x" size="16" /></button>
    </div>
@endif
@if ($errors->any() && ! old('_modal'))
    <div class="admin-alert admin-alert-error" role="alert">
        <x-admin.icon name="alert" size="18" />
        <div><strong>The last action could not be completed.</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    </div>
@endif
