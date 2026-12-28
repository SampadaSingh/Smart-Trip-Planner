<?php

namespace App\Services;

use App\Models\Attraction;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TripDraftService
{
    /**
     * Trip columns that no planner reads. Changing only these keeps the input revision, so the saved
     * itinerary stays current. A new column counts as a planning input until it is listed here.
     */
    private const NOT_PLANNING_INPUTS = ['title', 'description', 'status', 'archived_at', 'deleted_at',
        'created_at', 'updated_at', 'input_revision'];

    public function create(User $actor, array $data): Trip
    {
        return DB::transaction(function () use ($actor, $data) {
            // Match the account service lock so the defaults are one coherent snapshot.
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('create', Trip::class);
            $defaults = $user->preferences;
            $trip = $user->trips()->create([
                'title' => $data['title'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date'],
                'budget_currency' => ($data['guided_create'] ?? false) ? 'NPR' : $user->preferred_currency,
                'travel_pace' => $defaults?->default_travel_pace ?? 'balanced',
            ]);
            DB::table('trip_preferences')->insert([
                'trip_id' => $trip->id, 'indoor_outdoor_preference' => $defaults?->indoor_outdoor_preference ?? 'mixed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $trip->interests()->sync($user->defaultInterests()->where('is_active', true)->wherePivot('weight', '>', 0)->pluck('interest_tags.id')->mapWithKeys(fn ($id) => [$id => ['importance_weight' => 1.0]])->all());
            if ($defaults?->defaultTransportMode?->isSupported()) {
                $trip->transportModes()->attach($defaults->default_transport_mode_id);
            }
            $this->settings($trip, $data);
            $this->publish($trip, $data);
            $trip->save();

            return $trip->refresh();
        });
    }

    /** A trip stays a draft only while the traveller says so or it has nowhere to go yet. */
    private function publish(Trip $trip, array $data): void
    {
        if ($trip->status !== 'planned' && $trip->status !== 'completed') {
            $trip->status = ! ($data['save_draft'] ?? false) && app(TripLifecycle::class)->hasPlan($trip) ? 'planned' : 'draft';
        }
    }

    /**
     * A new draft with the same settings and places, so its dates can be set before it is planned.
     * Itineraries, expenses and companions stay with the original.
     */
    public function duplicate(User $actor, Trip $trip): Trip
    {
        return DB::transaction(function () use ($actor, $trip) {
            Gate::forUser($actor)->authorize('duplicate', $trip);
            $copy = $trip->replicate(['status', 'input_revision', 'deleted_at', 'archived_at']);
            $copy->status = 'draft';
            $copy->title = Str::limit('Copy of '.$trip->title, 180, '');
            $copy->save();
            // Day-specific choices only carry over while those dates are still ahead.
            $keepDates = $trip->state() === TripLifecycle::UPCOMING;
            $tables = ['trip_preferences', 'trip_destinations', 'trip_interests', 'trip_transport_modes', 'trip_attraction_preferences'];
            foreach ($keepDates ? [...$tables, 'trip_day_availabilities'] : $tables as $table) {
                foreach (DB::table($table)->where('trip_id', $trip->id)->get() as $row) {
                    $values = array_merge(Arr::except((array) $row, ['id']), ['trip_id' => $copy->id]);
                    if (! $keepDates && array_key_exists('visit_date', $values)) {
                        $values['visit_date'] = null;
                    }
                    DB::table($table)->insert($values);
                }
            }

            return $copy->refresh();
        });
    }

    public function update(User $actor, Trip $trip, array $data): Trip
    {
        return $this->mutate($actor, $trip, $data['input_revision'], 'update', function (Trip $locked) use ($data) {
            // A rename leaves the revision alone, so the name and description carry their own stale-tab check.
            abort_if(isset($data['details_token']) && $data['details_token'] !== self::detailsToken($locked), 409,
                'This trip changed in another tab. Reload before editing; your changes were not saved.');
            $before = $this->fingerprint($locked);
            $this->settings($locked, $data);
            $this->publish($locked, $data);

            return $before !== $this->fingerprint($locked);
        });
    }

    private function settings(Trip $trip, array $data): void
    {
        foreach (['start', 'end'] as $endpoint) {
            if (array_key_exists($endpoint.'_latitude', $data) || array_key_exists($endpoint.'_longitude', $data)) {
                $data[$endpoint.'_latitude'] = $data[$endpoint.'_latitude'] ?? null;
                $data[$endpoint.'_longitude'] = $data[$endpoint.'_longitude'] ?? null;
            }
        }
        if ($data['route_type'] === 'return_to_start') {
            $data['end_latitude'] = $data['end_longitude'] = $data['end_location_text'] = null;
        }
        if (array_key_exists('trip_type', $data)) {
            $data['trekking_route_id'] = in_array($data['trip_type'], ['hiking', 'trekking'], true) ? ($data['trekking_route_id'] ?? null) : null;
        }
        $trip->fill(Arr::only($data, ['title', 'description', 'trip_type', 'trekking_route_id', 'start_date', 'end_date', 'timezone', 'traveler_count',
            'budget_amount', 'budget_currency', 'budget_flexibility', 'travel_pace', 'route_type', 'daily_start_time', 'daily_end_time',
            'traveler_type',
            'start_location_text', 'end_location_text', 'start_latitude', 'start_longitude', 'end_latitude', 'end_longitude']));
        if (isset($data['indoor_outdoor_preference'])) {
            DB::table('trip_preferences')->updateOrInsert(['trip_id' => $trip->id], ['indoor_outdoor_preference' => $data['indoor_outdoor_preference'], 'updated_at' => now()]);
        }
        if (array_key_exists('destination_ids', $data)) {
            $trip->destinations()->detach();
            $trip->destinations()->attach(collect($data['destination_ids'])->mapWithKeys(fn ($id, $i) => [$id => ['sequence' => $i + 1]])->all());
            $trip->destination_id = $data['destination_ids'][0] ?? null;
        }
        if (array_key_exists('interests', $data)) {
            $trip->interests()->sync(collect($data['interests'])->mapWithKeys(fn ($row) => [$row['tag_id'] => ['importance_weight' => $row['weight']]])->all());
        }
        if (array_key_exists('transport_mode_ids', $data)) {
            $trip->transportModes()->sync($data['transport_mode_ids']);
            $primary = $data['primary_transport_mode_id'] ?? null;
            $trip->primary_transport_mode_id = $primary && in_array((string) $primary, array_map('strval', $data['transport_mode_ids']), true)
                ? $primary : (count($data['transport_mode_ids']) === 1 ? $data['transport_mode_ids'][0] : null);
        }
        if (array_key_exists('days', $data)) {
            DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->delete();
            foreach ($data['days'] as $day) {
                DB::table('trip_day_availabilities')->insert(['trip_id' => $trip->id] + $day);
            }
        }
        // Date changes discard only overrides now outside the trip; remaining dates use daily defaults.
        DB::table('trip_attraction_preferences')->where('trip_id', $trip->id)
            ->where(fn ($q) => $q->where('visit_date', '<', $data['start_date'])->orWhere('visit_date', '>', $data['end_date']))
            ->update(['visit_date' => null]);
        DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->where(fn ($q) => $q->where('date', '<', $data['start_date'])->orWhere('date', '>', $data['end_date']))->delete();
    }

    private function fingerprint(Trip $trip): string
    {
        // Normalize equivalent numeric/date/time representations through a save + refresh.
        $trip->save();
        $trip->refresh();

        return json_encode([
            Arr::except($trip->getAttributes(), self::NOT_PLANNING_INPUTS),
            DB::table('trip_preferences')->where('trip_id', $trip->id)->value('indoor_outdoor_preference'),
            DB::table('trip_destinations')->where('trip_id', $trip->id)->orderBy('sequence')->get(['destination_id', 'sequence']),
            DB::table('trip_interests')->where('trip_id', $trip->id)->orderBy('tag_id')->get(['tag_id', 'importance_weight']),
            DB::table('trip_transport_modes')->where('trip_id', $trip->id)->orderBy('transport_mode_id')->pluck('transport_mode_id'),
            DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->orderBy('date')->get(['date', 'starts_at', 'ends_at', 'is_rest_day']),
        ], JSON_THROW_ON_ERROR);
    }

    public static function detailsToken(Trip $trip): string
    {
        return sha1($trip->title."\0".$trip->description);
    }

    public function stops(User $actor, Trip $trip, array $data): Trip
    {
        return $this->mutate($actor, $trip, $data['input_revision'], 'update', function (Trip $locked) use ($data) {
            $existing = $locked->attractions()->get()->keyBy('id');
            $places = Attraction::with('destination')->whereIn('id', array_column($data['stops'], 'attraction_id'))->get()->keyBy('id');
            $rows = [];
            $order = 0;
            foreach ($data['stops'] as $i => $row) {
                $place = $places->get($row['attraction_id']);
                $previous = $place ? $existing->get($place->id) : null;
                if (! $place || ((! $place->is_active || ! $place->destination?->is_active)
                    && (! $previous || ($row['is_selected'] && ! $previous->pivot->is_selected)))) {
                    throw ValidationException::withMessages(["stops.$i.attraction_id" => 'Choose an active attraction in an active destination. Imported sources require administrator promotion.']);
                }
                if (($row['preference_type'] === 'excluded' && $row['is_selected']) || ($row['preference_type'] === 'must_visit' && ! $row['is_selected'])) {
                    throw ValidationException::withMessages(["stops.$i.is_selected" => 'Mandatory stops must be selected; excluded attractions cannot be selected.']);
                }
                $date = array_key_exists('visit_date', $row) ? $row['visit_date'] : $previous?->pivot->visit_date;
                if ($date !== null && ($date < $locked->start_date->format('Y-m-d') || $date > $locked->end_date->format('Y-m-d'))) {
                    throw ValidationException::withMessages(["stops.$i.visit_date" => 'Choose a day within this trip.']);
                }
                $rows[$row['attraction_id']] = ['preference_type' => $row['preference_type'], 'is_selected' => (bool) $row['is_selected'], 'stop_order' => $row['is_selected'] ? ++$order : null,
                    'visit_date' => $row['is_selected'] ? $date : null];
            }
            $before = $existing->mapWithKeys(fn ($p) => [$p->id => ['preference_type' => $p->pivot->preference_type, 'is_selected' => (bool) $p->pivot->is_selected, 'stop_order' => $p->pivot->stop_order === null ? null : (int) $p->pivot->stop_order, 'visit_date' => $p->pivot->visit_date]])->all();
            ksort($before);
            ksort($rows);
            if ($before === $rows) {
                return false;
            }
            // Release unique positions before any swap; preserve notes and IDs of retained rows.
            DB::table('trip_attraction_preferences')->where('trip_id', $locked->id)->update(['stop_order' => null]);
            $locked->attractions()->sync($rows);

            return true;
        });
    }

    public function archive(User $actor, Trip $trip, int $revision): Trip
    {
        return $this->mutate($actor, $trip, $revision, 'archive', function (Trip $locked) {
            $locked->forceFill(['archived_at' => now()])->save();

            return false;
        });
    }

    public function restore(User $actor, Trip $trip, int $revision): Trip
    {
        return $this->mutate($actor, $trip, $revision, 'restore', function (Trip $locked) {
            $locked->forceFill(['archived_at' => null])->save();

            return false;
        });
    }

    public function complete(User $actor, Trip $trip, int $revision): Trip
    {
        return $this->mutate($actor, $trip, $revision, 'complete', function (Trip $locked) {
            $locked->forceFill(['status' => 'completed'])->save();

            return false;
        });
    }

    public function delete(User $actor, Trip $trip, int $revision): Trip
    {
        return $this->mutate($actor, $trip, $revision, 'delete', function (Trip $locked) {
            $locked->delete();

            return false;
        });
    }

    /** $change returns true only when it altered something a planner reads. */
    private function mutate(User $actor, Trip $trip, int $revision, string $ability, callable $change): Trip
    {
        return DB::transaction(function () use ($actor, $trip, $revision, $ability, $change) {
            $locked = Trip::withTrashed()->lockForUpdate()->findOrFail($trip->id);
            Gate::forUser($actor)->authorize($ability, $locked);
            abort_if($locked->input_revision !== $revision, 409, 'This trip changed in another tab. Reload before editing; your changes were not saved.');
            if ($change($locked)) {
                // CAS additionally protects drivers without row locks (SQLite).
                $changed = Trip::withTrashed()->whereKey($locked->id)->where('input_revision', $revision)->update(['input_revision' => $revision + 1, 'updated_at' => now()]);
                abort_unless($changed === 1, 409, 'This trip changed. Reload before editing.');
            }

            return $locked->refresh();
        });
    }

    public function selection(Trip $trip): array
    {
        return ['input_revision' => $trip->input_revision, 'stops' => $trip->attractions()->with(['category', 'destination', 'tags', 'weeklyHours', 'dateExceptions'])->get()->map(function ($place) {
            return app(GeographicCatalogService::class)->serialize($place) + [
                'attraction_id' => $place->id, 'preference_type' => $place->pivot->preference_type,
                'is_selected' => (bool) $place->pivot->is_selected, 'stop_order' => $place->pivot->stop_order,
                'visit_date' => $place->pivot->visit_date,
                'readiness' => app(PlanningReadinessService::class)->check($place),
            ];
        })->all()];
    }
}
