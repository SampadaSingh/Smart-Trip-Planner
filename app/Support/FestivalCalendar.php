<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Festivals and holidays from database/data/festivals.php. */
class FestivalCalendar
{
    /** @return Collection<int, array{name: string, from: Carbon, to: Carbon, towns: list<string>, level: string, advice: string}> */
    public static function events(): Collection
    {
        return collect((require database_path('data/festivals.php'))['events'])->map(fn (array $event) => [
            'name' => $event[0], 'from' => Carbon::parse($event[1]), 'to' => Carbon::parse($event[2]),
            'towns' => $event[3], 'level' => $event[4], 'advice' => $event[5],
        ]);
    }

    public static function coveredUntil(): Carbon
    {
        return Carbon::parse((require database_path('data/festivals.php'))['covered_until']);
    }

    /**
     * Events that fall on the trip's dates and reach one of its destinations. A trip with no
     * destination yet is shown the nationwide ones.
     */
    public static function forTrip(Trip $trip): Collection
    {
        $towns = $trip->destinations->pluck('name')->push($trip->primaryDestination?->name)->filter()->all();
        $start = $trip->start_date->format('Y-m-d');
        $end = $trip->end_date->format('Y-m-d');

        return self::events()->filter(fn (array $event) => $event['from']->format('Y-m-d') <= $end
            && $event['to']->format('Y-m-d') >= $start
            && ($event['towns'] === [] || array_intersect($event['towns'], $towns) !== []))->values();
    }

    public static function dates(array $event): string
    {
        return $event['from']->isSameDay($event['to'])
            ? $event['from']->format('D, M j, Y')
            : $event['from']->format('M j').' – '.$event['to']->format('M j, Y');
    }
}
