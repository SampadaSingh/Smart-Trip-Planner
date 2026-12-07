<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripExpenseMember;
use App\Services\Expenses\TripExpenses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExpenseMemberController extends Controller
{
    public function store(Request $request, Trip $trip, TripExpenses $expenses)
    {
        Gate::authorize('manageExpenses', $trip);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190']]);
        $email = mb_strtolower(trim($data['email']));
        if ($email === mb_strtolower($request->user()->email)) {
            throw ValidationException::withMessages(['email' => 'You are already part of this trip.']);
        }
        DB::transaction(function () use ($trip, $expenses, $data, $email) {
            Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $expenses->owner($trip);
            $existing = $trip->expenseMembers()->where('email', $email)->first();
            if ($existing && $existing->status !== 'revoked') {
                throw ValidationException::withMessages(['email' => 'This email has already been added to the trip.']);
            }
            if ($trip->expenseMembers()->where('status', '!=', 'revoked')->count() >= 50) {
                throw ValidationException::withMessages(['email' => 'A trip supports up to 50 expense participants.']);
            }
            TripExpenseMember::updateOrCreate(['trip_id' => $trip->id, 'email' => $email], ['name' => $data['name'], 'status' => 'pending', 'user_id' => null]);
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'sharing'])->with('status', 'Tripmate added. Share their invitation link so they can join with this email.');
    }

    public function destroy(Request $request, Trip $trip, TripExpenseMember $member)
    {
        Gate::authorize('manageExpenses', $trip);
        abort_unless($member->trip_id === $trip->id, 404);
        abort_if($member->user_id === $trip->user_id, 422, 'The trip owner cannot be removed.');
        DB::transaction(function () use ($trip, $member) {
            Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $member->update(['status' => 'revoked']);
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'sharing'])->with('status', 'Tripmate access removed. Past expense shares are retained.');
    }

    public function invitation(Request $request, TripExpenseMember $member)
    {
        abort_unless($member->email === mb_strtolower($request->user()->email) && $member->status === 'pending', 403, 'Sign in with the invited email to accept this invitation.');
        $trip = Trip::with('user:id,name')->findOrFail($member->trip_id);

        return view('traveler.expenses.invitation', compact('trip', 'member'));
    }

    public function accept(Request $request, TripExpenseMember $member)
    {
        abort_unless($member->email === mb_strtolower($request->user()->email), 403);
        DB::transaction(function () use ($request, $member) {
            Trip::whereKey($member->trip_id)->lockForUpdate()->firstOrFail();
            $member = TripExpenseMember::whereKey($member->id)->lockForUpdate()->firstOrFail();
            abort_unless($member->status === 'pending' || ($member->status === 'accepted' && $member->user_id === $request->user()->id), 403);
            $member->update(['user_id' => $request->user()->id, 'status' => 'accepted']);
        });

        return to_route('traveler.expenses.show', $member->trip_id)->with('status', 'You joined this trip’s shared expenses.');
    }
}
