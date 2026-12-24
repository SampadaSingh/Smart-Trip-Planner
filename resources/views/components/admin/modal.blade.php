@props(['id', 'title', 'size' => 'md'])
{{-- Inline dialog for content already on the page (opened by data-modal-open="id"). --}}
<dialog {{ $attributes->class(['admin-modal', 'admin-modal-'.$size]) }} id="{{ $id }}" data-admin-modal aria-labelledby="{{ $id }}-title">
    <div class="admin-modal-panel">
        <header class="admin-modal-header">
            <h2 id="{{ $id }}-title">{{ $title }}</h2>
            <button type="button" class="admin-icon-button" data-modal-close aria-label="Close dialog"><x-admin.icon name="x" /></button>
        </header>
        <div class="admin-modal-content">{{ $slot }}</div>
    </div>
</dialog>
