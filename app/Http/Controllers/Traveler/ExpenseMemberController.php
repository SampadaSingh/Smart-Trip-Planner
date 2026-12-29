<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripExpenseMember;
use App\Models\User;
use App\Services\Expenses\TripExpenses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseMemberController extends Controller
{
    public function store(Request $request, Trip $trip, TripExpenses $expenses)
    {
        Gate::authorize('manageExpenses', $trip);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190']]);
        $email = mb_strtolower(trim($data['email']));
        if ($email === mb_strtolower($request->user()->email)) {
            throw ValidationException::withMessages(['email' => 'You are already part of this trip.']);
        }
        DB::transaction(function () use ($request, $trip, $expenses, $data, $email) {
            Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $expenses->owner($trip);
            $existing = $trip->expenseMembers()->where('email', $email)->first();
            if ($existing && ! in_array($existing->status, TripExpenseMember::GONE, true)) {
                throw ValidationException::withMessages(['email' => 'This email has already been added to the trip.']);
            }
            if ($trip->expenseMembers()->whereNotIn('status', TripExpenseMember::GONE)->count() >= 50) {
                throw ValidationException::withMessages(['email' => 'A trip supports up to 50 expense participants.']);
            }
            // A name the owner typed, else the one they used before. An account's own name is not looked up.
            $name = trim((string) ($data['name'] ?? '')) ?: (self::pastTripmates($request->user())[$email] ?? Str::before($email, '@'));
            TripExpenseMember::updateOrCreate(['trip_id' => $trip->id, 'email' => $email], [
                'name' => $name, 'status' => 'pending',
                'user_id' => User::whereRaw('lower(email) = ?', [$email])->value('id'),
            ]);
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'sharing'])
            ->with('status', 'Invitation sent. It appears in their account when they sign in with that email.');
    }

    /** @return array<string, string> Email => name of people this user has shared a trip with before. */
    public static function pastTripmates(User $user): array
    {
        return TripExpenseMember::whereHas('trip', fn ($trip) => $trip->where('user_id', $user->id))
            ->where('email', '!=', mb_strtolower($user->email))->orderBy('id')->pluck('name', 'email')->all();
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

    public function accept(Request $request, TripExpenseMember $member)
    {
        $this->answer($request, $member, 'accepted');

        return to_route('traveler.expenses.show', $member->trip_id)->with('status', 'You joined this trip’s shared expenses.');
    }

    public function decline(Request $request, TripExpenseMember $member)
    {
        $this->answer($request, $member, 'declined');

        return back()->with('status', 'Invitation declined.');
    }

    private function answer(Request $request, TripExpenseMember $member, string $status): void
    {
        DB::transaction(function () use ($request, $member, $status) {
            Trip::whereKey($member->trip_id)->lockForUpdate()->firstOrFail();
            // A repeated click on Accept is harmless; anything else needs an invitation that is still open.
            $repeat = $status === 'accepted' && TripExpenseMember::whereKey($member->id)
                ->where('status', 'accepted')->where('user_id', $request->user()->id)->exists();
            if ($repeat) {
                return;
            }
            $open = TripExpenseMember::invitationsFor($request->user())->whereKey($member->id)->lockForUpdate()->first();
            abort_unless($open !== null, 403, 'This invitation is not open for your account.');
            $open->update(['user_id' => $request->user()->id, 'status' => $status]);
        });
    }
}
