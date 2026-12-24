<?php

namespace App\Services;

use App\Models\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The only place a trip's lifecycle state is worked out.
 *
 * Stored facts are few: `status` says draft (unfinished), planned (properly created) or completed
 * (marked by hand); `archived_at` and `deleted_at` record the two manual removals. Upcoming, current
 * and automatically completed are read from the dates each time, so they are right even if nothing
 * ran for days. "Today" is the date in the trip's own timezone, and both trip dates are inclusive.
 */
final class TripLifecycle
{
    public const DRAFT = 'draft';

    public const UPCOMING = 'upcoming';

    public const CURRENT = 'current';

    public const COMPLETED = 'completed';

    public const ARCHIVED = 'archived';

    public const DELETED = 'deleted';

    /** States whose settings, places and itinerary can still be changed. */
    public const EDITABLE = [self::DRAFT, self::UPCOMING, self::CURRENT];

    public const DEFAULT_TIMEZONE = 'Asia/Kathmandu';

    private const LABELS = [
        self::DRAFT => 'Draft', self::UPCOMING => 'Upcoming', self::CURRENT => 'Current',
        self::COMPLETED => 'Completed', self::ARCHIVED => 'Archived', self::DELETED => 'Deleted',
    ];

    public function state(Trip $trip): string
    {
        if ($trip->trashed()) {
            return self::DELETED;
        }
        if ($trip->archived_at !== null) {
            return self::ARCHIVED;
        }
        if ($trip->status === 'draft') {
            return self::DRAFT;
        }
        $today = $this->today($trip->timezone);

        return match (true) {
            $trip->status === 'completed', $trip->end_date->format('Y-m-d') < $today => self::COMPLETED,
            $trip->start_date->format('Y-m-d') > $today => self::UPCOMING,
            default => self::CURRENT,
        };
    }

    public function label(string $state): string
    {
        return self::LABELS[$state];
    }

    /** Which day of the trip today is, counting from 1. */
    public function dayNumber(Trip $trip): int
    {
        return (int) CarbonImmutable::parse($trip->start_date->format('Y-m-d'))->diffInDays($this->today($trip->timezone)) + 1;
    }

    /** Whether a trip has enough to stop being an unfinished draft: somewhere to go. Dates are always required. */
    public function hasPlan(Trip $trip): bool
    {
        return $trip->destination_id !== null || $trip->trekking_route_id !== null || $trip->destinations()->exists();
    }

    /** Limits a trip query to one or more lifecycle states. Deleted trips stay hidden by soft deletes. */
    public function filter(Builder|Relation $query, string ...$states): Builder|Relation
    {
        $zones = Trip::query()->distinct()->pluck('timezone')->all() ?: [self::DEFAULT_TIMEZONE];

        return $query->where(function ($any) use ($states, $zones) {
            foreach ($states as $state) {
                $any->orWhere(fn ($q) => $this->constrain($q, $state, $zones));
            }
        });
    }

    private function constrain($query, string $state, array $zones): void
    {
        if ($state === self::ARCHIVED) {
            $query->whereNotNull('archived_at');

            return;
        }
        $query->whereNull('archived_at');
        if ($state === self::DRAFT) {
            $query->where('status', 'draft');

            return;
        }
        $query->where('status', '!=', 'draft');
        if ($state !== self::COMPLETED) {
            $query->where('status', '!=', 'completed');
        }
        $query->where(function ($any) use ($state, $zones) {
            if ($state === self::COMPLETED) {
                $any->orWhere('status', 'completed');
            }
            foreach ($zones as $zone) {
                $today = $this->today($zone);
                $any->orWhere(function ($q) use ($state, $zone, $today) {
                    $q->where('timezone', $zone);
                    match ($state) {
                        self::UPCOMING => $q->whereDate('start_date', '>', $today),
                        self::CURRENT => $q->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today),
                        self::COMPLETED => $q->whereDate('end_date', '<', $today),
                    };
                });
            }
        });
    }

    private function today(?string $timezone): string
    {
        return CarbonImmutable::now($timezone ?: self::DEFAULT_TIMEZONE)->toDateString();
    }
}
