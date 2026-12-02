@extends('layouts.admin')
@section('title', 'Planning references')
@section('content')
<a class="text-link" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
<header class="workspace-welcome mt-6"><div><p class="eyebrow">Planning references</p><h1>{{ ucfirst(str_replace('-', ' ', $kind)) }}</h1><p>Edit database-managed references. Deactivation preserves existing associations and saved records.</p></div><a class="button button-primary" href="{{ route('admin.geographic.references.create', $kind) }}">Create reference</a></header>
<nav class="flex flex-wrap gap-4 my-6" aria-label="Planning reference sections">@foreach(['categories'=>'Attraction categories','interests'=>'Interest tags','transport-modes'=>'Transport modes','transport-rates'=>'Transport rates'] as $key=>$label)<a class="text-link" href="{{ route('admin.geographic.references.index', $key) }}" @if($kind===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
<p class="field-hint">Provider profiles configured for routing: {{ implode(', ', config('geographic.osrm.profiles', [])) ?: 'None' }}. A transport name alone does not establish routing support. Unknown rates are not free travel.</p>
<div class="geographic-table-wrap mt-5"><table class="geographic-table"><thead><tr><th>Reference</th><th>Details</th><th>Availability</th><th>Action</th></tr></thead><tbody>
@forelse($records as $record)<tr><td>{{ $kind==='transport-rates' ? ($record->mode?->name ?? 'Unavailable mode').' #'.$record->id : $record->name }}</td><td>
@if($kind==='transport-rates'){{ $record->destination?->name ?? 'All destinations (fallback)' }}<br>{{ $record->rate_method }} · {{ $record->currency }} · {{ $record->fare_basis ?? 'Unknown fare basis' }}<br>{{ $record->effective_from?->format('Y-m-d') ?? 'Unknown start' }} to {{ $record->effective_to?->format('Y-m-d') ?? 'No end date' }}<br>{{ $record->verified_at ? 'Verified '.$record->verified_at->format('Y-m-d') : 'Unverified rate; planning evidence incomplete' }}
@elseif($kind==='transport-modes'){{ $record->mode_code }} · {{ $record->routing_profile ?? 'No routing profile assigned' }}<br>{{ $record->isSupported() ? 'Configured provider supports this profile' : 'Unavailable for traveler routing choices' }}
@else{{ $record->slug }}<br>{{ $record->description ?? 'No description supplied' }}@endif
</td><td>{{ $record->is_active ? 'Active' : 'Inactive' }}</td><td><a class="text-link" href="{{ route('admin.geographic.references.edit', ['kind'=>$kind,'reference'=>$record->id]) }}">Edit reference</a></td></tr>@empty<tr><td colspan="4">No references yet. Create sourced planning data when available.</td></tr>@endforelse
</tbody></table></div>{{ $records->links() }}
@endsection
