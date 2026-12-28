{{-- Interests are on or off; every selected one counts the same. --}}
@props(['tags', 'selected' => []])
@php($selectedIds = array_map('strval', array_filter((array) $selected, 'is_scalar')))
<input type="hidden" name="interests_present" value="1">
<div {{ $attributes->class(['flex flex-wrap gap-2']) }}>
    @forelse($tags as $tag)
        <label class="cursor-pointer">
            <input type="checkbox" name="interest_tag_ids[]" value="{{ $tag->id }}" class="peer sr-only" @checked(in_array((string) $tag->id, $selectedIds, true))>
            <span class="inline-flex min-h-11 items-center rounded-full border border-line px-4 text-sm peer-checked:border-brand peer-checked:bg-sage peer-checked:text-brand-deep peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">{{ $tag->name }}</span>
        </label>
    @empty
        <p class="field-hint">No interests are available yet. Choices will appear when curated interests are added.</p>
    @endforelse
</div>
