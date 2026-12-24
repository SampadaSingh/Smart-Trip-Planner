@extends('layouts.admin')

@section('title', 'Users')

@section('content')
    <x-admin.page-header title="Users" description="Traveler and administrator accounts registered on the platform." />

    <section class="admin-card admin-card-flush">
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.users.index')" :value="$filters['q'] ?? ''" placeholder="Search name or email" label="Search users" :clear="(bool) array_filter($filters)">
                <x-admin.select name="role" label="Role" placeholder="All roles" :options="['traveler' => 'Traveler', 'admin' => 'Administrator']" :selected="$filters['role'] ?? ''" />
                <x-admin.select name="status" label="Status" placeholder="Any status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :selected="$filters['status'] ?? ''" />
            </x-admin.search-bar>
            <span class="admin-result-count">{{ number_format($users->total()) }} {{ \Illuminate\Support\Str::plural('account', $users->total()) }}</span>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col" class="num">Trips</th><th scope="col">Registered</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr data-user-row="{{ $user->id }}">
                            <td class="admin-strong">{{ $user->name }}</td>
                            <td class="admin-muted">{{ $user->email }}</td>
                            <td><x-admin.badge :tone="$user->role === 'admin' ? 'blue' : 'neutral'">{{ $user->role === 'admin' ? 'Administrator' : 'Traveler' }}</x-admin.badge></td>
                            <td><x-admin.badge :tone="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-admin.badge></td>
                            <td class="num">{{ number_format($user->trips_count) }}</td>
                            <td class="admin-nowrap">{{ $user->created_at?->format('M j, Y') }}</td>
                            <td class="admin-row-actions"><x-admin.row-action :href="route('admin.users.show', $user->id)" icon="eye" :label="'View '.$user->name" title="User details" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-admin.empty-state icon="users">No accounts match these filters.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())<div class="admin-pagination">{{ $users->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
