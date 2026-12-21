@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
    <x-admin.page-header title="Settings" description="Planning references are editable here. Server configuration is shown read-only; secrets are never displayed." />

    <div class="admin-grid admin-grid-2">
        @foreach ([
            ['kind' => 'categories', 'title' => 'Attraction categories', 'records' => $categories, 'icon' => 'landmark', 'tone' => 'yellow', 'count' => fn ($record) => number_format($record->attractions_count).' places'],
            ['kind' => 'interests', 'title' => 'Interest tags', 'records' => $interests, 'icon' => 'tag', 'tone' => 'green', 'count' => fn ($record) => $record->slug],
        ] as $group)
            <section class="admin-card admin-card-flush" aria-labelledby="settings-{{ $group['kind'] }}">
                <div class="admin-card-heading admin-card-heading-pad">
                    <h2 id="settings-{{ $group['kind'] }}">{{ $group['title'] }} <span class="admin-count">{{ $group['records']->count() }}</span></h2>
                    <a class="admin-btn admin-btn-secondary admin-btn-sm" href="{{ route('admin.geographic.references.create', $group['kind']) }}" data-modal-url="{{ route('admin.geographic.references.create', $group['kind']) }}" data-modal-title="Add {{ \Illuminate\Support\Str::singular(strtolower($group['title'])) }}"><x-admin.icon name="plus" size="14" />Add</a>
                </div>
                @if ($group['records']->isEmpty())
                    <x-admin.empty-state :icon="$group['icon']">None recorded yet.</x-admin.empty-state>
                @else
                    <div class="admin-table-wrap admin-table-scroll">
                        <table class="admin-table admin-table-compact">
                            <thead><tr><th scope="col">Name</th><th scope="col">Details</th><th scope="col">Status</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($group['records'] as $record)
                                    <tr>
                                        <td class="admin-strong">{{ $record->name }}</td>
                                        <td class="admin-muted">{{ $group['count']($record) }}</td>
                                        <td><x-admin.badge :tone="$record->is_active ? 'green' : 'neutral'">{{ $record->is_active ? 'Active' : 'Inactive' }}</x-admin.badge></td>
                                        <td class="admin-row-actions"><x-admin.row-action :href="route('admin.geographic.references.edit', [$group['kind'], $record->id])" icon="pencil" :label="'Edit '.$record->name" :title="'Edit '.$record->name" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    </div>

    <h2 class="admin-section-title">Server configuration <x-admin.badge>Read-only</x-admin.badge></h2>
    <div class="admin-grid admin-grid-2">
        @foreach ($groups as $title => $values)
            <section class="admin-card" aria-labelledby="settings-{{ \Illuminate\Support\Str::slug($title) }}">
                <div class="admin-card-heading"><h2 id="settings-{{ \Illuminate\Support\Str::slug($title) }}">{{ $title }}</h2></div>
                <dl class="admin-details admin-details-1">
                    @foreach ($values as $name => $value)<div><dt>{{ $name }}</dt><dd>{{ $value === null || $value === '' ? 'Not set' : $value }}</dd></div>@endforeach
                </dl>
            </section>
        @endforeach
    </div>
@endsection
