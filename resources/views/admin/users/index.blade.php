@extends('layouts.admin')

@section('title', 'Users')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Platform management</p>
            <h1>Users</h1>
            <p>Traveler and administrator accounts. Roles are granted from the command line with <code>php artisan app:promote-admin</code>.</p>
        </div>
    </header>

    <section class="admin-card">
        <form method="GET" action="{{ route('admin.users.index') }}" class="admin-filters" role="search" aria-label="Filter users">
            <div class="form-field is-wide"><label for="user-q">Name or email</label><input id="user-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
            <div class="form-field"><label for="user-role">Role</label>
                <select id="user-role" name="role"><option value="">All roles</option>@foreach (['traveler' => 'Traveler', 'admin' => 'Administrator'] as $value => $label)<option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="user-status">Status</label>
                <select id="user-status" name="status"><option value="">Any status</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select>
            </div>
            <button class="button button-primary button-small" type="submit">Filter</button>
            @if (array_filter($filters))<a class="text-link" href="{{ route('admin.users.index') }}">Clear</a>@endif
        </form>

        <p class="admin-hint">{{ number_format($users->total()) }} matching {{ \Illuminate\Support\Str::plural('account', $users->total()) }}</p>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col" class="num">Trips</th><th scope="col">Created</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr data-user-row="{{ $user->id }}">
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td><span class="admin-badge">{{ $user->role === 'admin' ? 'Administrator' : 'Traveler' }}</span></td>
                            <td><span @class(['admin-badge', 'is-good' => $user->is_active, 'is-bad' => ! $user->is_active])>{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="num">{{ number_format($user->trips_count) }}</td>
                            <td>{{ $user->created_at?->format('M j, Y') }}</td>
                            <td><a class="text-link" href="{{ route('admin.users.show', $user->id) }}">Details</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="admin-empty">No accounts match these filters.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $users->links() }}</div>
    </section>
@endsection
