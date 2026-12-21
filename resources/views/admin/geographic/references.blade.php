@extends('layouts.admin')

@section('title', 'Planning references')

@php($titles = ['categories' => 'Attraction categories', 'interests' => 'Interest tags', 'transport-modes' => 'Transport modes', 'transport-rates' => 'Transport rates'])

@section('content')
    <x-admin.page-header :title="$titles[$kind]" description="Database-managed planning references. Deactivation preserves existing associations and saved records.">
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.geographic.references.create', $kind) }}" data-modal-url="{{ route('admin.geographic.references.create', $kind) }}" data-modal-size="{{ $kind === 'transport-rates' ? 'lg' : 'md' }}" data-modal-title="Add reference"><x-admin.icon name="plus" size="16" />Add</a>
    </x-admin.page-header>

    <nav class="admin-tabs" aria-label="Planning reference sections">
        @foreach ($titles as $key => $title)
            <a href="{{ route('admin.geographic.references.index', $key) }}" @if ($kind === $key) aria-current="page" @endif>{{ $title }}</a>
        @endforeach
    </nav>

    <section class="admin-card admin-card-flush">
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Reference</th><th scope="col">Details</th><th scope="col">Status</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td class="admin-strong">{{ $kind === 'transport-rates' ? ($record->mode?->name ?? 'Unavailable mode').' #'.$record->id : $record->name }}</td>
                            <td class="admin-muted">
                                @if ($kind === 'transport-rates')
                                    {{ $record->destination?->name ?? 'All destinations (fallback)' }} · {{ str_replace('_', ' ', $record->rate_method) }} · {{ $record->currency }}
                                    <small>{{ $record->effective_from?->format('M j, Y') ?? 'Unknown start' }} to {{ $record->effective_to?->format('M j, Y') ?? 'no end date' }} · {{ $record->verified_at ? 'verified '.$record->verified_at->format('M j, Y') : 'unverified' }}</small>
                                @elseif ($kind === 'transport-modes')
                                    {{ $record->mode_code }} · {{ $record->routing_profile ?? 'No routing profile' }}
                                @else
                                    {{ $record->slug }}@if ($record->description)<small>{{ \Illuminate\Support\Str::limit($record->description, 90) }}</small>@endif
                                @endif
                            </td>
                            <td><x-admin.badge :tone="$record->is_active ? 'green' : 'neutral'">{{ $record->is_active ? 'Active' : 'Inactive' }}</x-admin.badge></td>
                            <td class="admin-row-actions"><x-admin.row-action :href="route('admin.geographic.references.edit', ['kind' => $kind, 'reference' => $record->id])" icon="pencil" label="Edit reference" title="Edit reference" :size="$kind === 'transport-rates' ? 'lg' : 'md'" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-admin.empty-state icon="tag">No references yet.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($records->hasPages())<div class="admin-pagination">{{ $records->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
