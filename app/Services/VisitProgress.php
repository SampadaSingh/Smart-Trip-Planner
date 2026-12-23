<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What actually happened to each planned visit: started, done or skipped, with real times when given. */
final class VisitProgress
{
    public const STATUSES = ['planned', 'in_progress', 'completed', 'skipped'];

    /**
     * @param  object  $stop  itinerary_stops row
     * @param  string  $date  the day the visit is planned for
     * @param  ?string  $from  actual arrival, H:i on that day
     * @param  ?string  $to  actual departure, H:i on that day
     */
    public function record(User $user, object $stop, string $date, string $timezone, string $status, ?string $from = null, ?string $to = null): void
    {
        $now = CarbonImmutable::now($timezone);
        if (in_array($status, ['in_progress', 'completed'], true) && $date > $now->toDateString()) {
            throw ValidationException::withMessages(['status' => 'This visit is planned for a later day. You can mark it from '.CarbonImmutable::parse($date)->format('F j').'.']);
        }
        $at = fn (?string $time) => $time === null ? null : CarbonImmutable::parse($date.' '.$time, $timezone)->utc();
        if ($from !== null && $to !== null && $at($to)->lessThanOrEqualTo($at($from))) {
            throw ValidationException::withMessages(['actual_end' => 'The leaving time must be after the arrival time.']);
        }

        DB::transaction(function () use ($user, $stop, $date, $status, $from, $to, $at, $now) {
            $records = DB::table('visit_records')->where('itinerary_stop_id', $stop->id)->where('user_id', $user->id)->where('is_simulated', false);
            $previous = (clone $records)->orderByDesc('id')->first();
            // One record holds the current state, so undoing a mistake also takes it out of travel history.
            $records->delete();
            DB::table('itinerary_stops')->where('id', $stop->id)->update(['status' => $status, 'updated_at' => now()]);
            if ($status === 'planned') {
                return;
            }
            // A button pressed on the day itself records the current time; later entries only keep typed times.
            $today = $date === $now->toDateString();
            $start = $at($from) ?? ($previous?->actual_start_at ? CarbonImmutable::parse($previous->actual_start_at, 'UTC') : null)
                ?? ($status === 'in_progress' && $today ? $now->utc() : null);
            $end = $at($to) ?? ($status === 'completed' && $today && $from === null && $start ? $now->utc() : null);
            if ($status === 'skipped') {
                $start = $end = null;
            }
            DB::table('visit_records')->insert([
                'itinerary_stop_id' => $stop->id,
                'user_id' => $user->id,
                'action_type' => $status === 'in_progress' ? 'started' : $status,
                'actual_start_at' => $start,
                'actual_end_at' => $end,
                'actual_duration_minutes' => $start && $end && $end->greaterThan($start) ? (int) round($start->diffInMinutes($end)) : null,
            ]);
        });
    }

    /** Keeps progress when a re-planned version replaces the active one. */
    public function carryOver(int $fromVersion, int $toVersion): void
    {
        $stops = fn (int $version) => DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $version)->select('stop.id', 'stop.attraction_id', 'stop.trekking_stage_id', 'stop.status')->get();
        $key = fn (object $stop) => $stop->attraction_id ? 'place-'.$stop->attraction_id : ($stop->trekking_stage_id ? 'stage-'.$stop->trekking_stage_id : null);
        $done = $stops($fromVersion)->filter(fn ($stop) => $stop->status !== 'planned' && $key($stop))->keyBy($key);
        foreach ($stops($toVersion) as $stop) {
            if (! $key($stop) || ! ($old = $done->get($key($stop)))) {
                continue;
            }
            DB::table('itinerary_stops')->where('id', $stop->id)->update(['status' => $old->status]);
            DB::table('visit_records')->where('itinerary_stop_id', $old->id)->update(['itinerary_stop_id' => $stop->id]);
        }
    }
}
