<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    use RendersAdminModals;

    /** Columns safe to render; password and remember_token are never selected. */
    private const COLUMNS = ['id', 'name', 'email', 'phone', 'role', 'is_active', 'preferred_currency', 'email_verified_at', 'created_at', 'updated_at'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'in:traveler,admin'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $users = User::query()->select(self::COLUMNS)->withCount('trips')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'filters' => $filters]);
    }

    public function show(Request $request, int $user): View
    {
        $record = User::query()->select(self::COLUMNS)->withCount('trips')->findOrFail($user);

        return $this->modalView($request, 'admin.users.partials.details', [
            'user' => $record,
            'trips' => $record->trips()->latest('id')->limit(5)->get(['id', 'user_id', 'title', 'trip_type', 'status', 'start_date', 'end_date', 'timezone', 'archived_at']),
            'savedPlaces' => $record->savedPlaces()->count(),
        ], $record->name, 'admin.users.index');
    }
}
