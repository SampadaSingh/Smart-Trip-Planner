@extends('layouts.admin')

@section('title', 'Package import history')

@section('content')
    <x-admin.page-header title="Import history" description="Runs of php artisan catalog:import-nepal-himalayan-hiker and the earlier trek reference import. Dry runs write report files only and are not listed." />
    @include('admin.travel-packages.partials.tabs')
    <section class="admin-card admin-card-flush">
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Run</th><th scope="col">Status</th><th scope="col">Discovered</th><th scope="col">Result</th><th scope="col">Earlier rows</th><th scope="col">Errors</th></tr></thead>
                <tbody>
                    @forelse ($runs as $run)
                        @php
                            $report = $run->error_report ?? [];
                            $errors = $report['errors'] ?? [];
                            $replacement = $report['replacement'] ?? null;
                        @endphp
                        <tr>
                            <td class="admin-strong admin-nowrap">#{{ $run->id }}<small>{{ $run->started_at?->format('M j, Y H:i') }}</small></td>
                            <td><x-admin.badge :tone="['succeeded' => 'green', 'partial' => 'yellow', 'failed' => 'red'][$run->status] ?? 'neutral'">{{ ucfirst($run->status) }}</x-admin.badge></td>
                            <td>@forelse ($report['discovery']['categories'] ?? [] as $category => $row)<small>{{ ucfirst(str_replace('-', ' ', $category)) }}: {{ $row['discovered'] }}</small>@empty — @endforelse @isset($report['discovery']['unique_packages'])<strong>{{ $report['discovery']['unique_packages'] }} unique</strong>@endisset</td>
                            <td>@foreach (array_filter($run->counters ?? []) as $name => $count)<small>{{ ucfirst(str_replace('_', ' ', $name)) }}: {{ $count }}</small>@endforeach</td>
                            <td>@if ($replacement){{ $replacement['deleted'] }} removed, {{ $replacement['superseded'] }} superseded, {{ $replacement['kept'] }} kept @if ($replacement['backup'])<small>Backup: storage/app/private/{{ $replacement['backup'] }}</small>@endif @else — @endif</td>
                            <td>
                                @if ($errors)
                                    <details><summary class="admin-link">{{ count($errors) }} {{ \Illuminate\Support\Str::plural('page', count($errors)) }}</summary><ul class="admin-list">@foreach ($errors as $error)<li>{{ $error['name'] }}<br><span class="admin-muted">{{ $error['reason'] }}</span></li>@endforeach</ul></details>
                                    <a class="admin-link" href="{{ route('admin.geographic.imports.errors', $run) }}">Download CSV</a>
                                @else
                                    {{ $run->error ?? 'None' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-admin.empty-state icon="database">No package import has been run yet.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($runs->hasPages())<div class="admin-pagination">{{ $runs->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
