<?php

namespace App\Services\Planning;

use App\Models\Attraction;
use Carbon\CarbonImmutable;

class OpeningHoursService
{
    public function rows(Attraction $place): array
    {
        $place->loadMissing(['weeklyHours', 'dateExceptions']);
        $weekly = $place->weeklyHours->map(fn ($row) => $this->row($row->toArray()))->all();
        $exceptions = $place->dateExceptions->map(fn ($row) => $this->row($row->toArray()))->all();
        foreach ($exceptions as $index => $row) {
            $exceptions[$index]['exception_date'] = $place->dateExceptions[$index]->exception_date->format('Y-m-d');
            $exceptions[$index]['verified_at'] = $place->dateExceptions[$index]->verified_at?->format('Y-m-d');
        }

        return [$weekly, $exceptions];
    }

    private function row(array $row): array
    {
        foreach (['opens_at', 'closes_at'] as $field) {
            $row[$field] = isset($row[$field]) ? substr($row[$field], 0, 5) : null;
        }

        return $row;
    }

    public function completeWeek(array $weekly): bool
    {
        $days = array_values(array_unique(array_map('intval', array_column($weekly, 'day_of_week'))));
        sort($days);

        return $days === range(0, 6);
    }

    public function reviewErrors(Attraction $place, array $weekly, array $exceptions): array
    {
        if ($place->hours_status !== 'reviewed') {
            return [];
        }
        $errors = [];
        if (! $this->completeWeek($weekly)) {
            $errors['weekly_hours'] = 'Reviewed hours require an explicit open, all-day or closed rule for every weekday.';
        }
        foreach (['hours_timezone', 'hours_source_notes', 'hours_verified_at'] as $field) {
            if (! filled($place->$field)) {
                $errors[$field] = 'Reviewed hours require timezone, source notes and a verification date.';
            }
        }
        foreach ($exceptions as $index => $exception) {
            if (! filled($exception['verified_at'] ?? null)) {
                $errors["date_exceptions.{$index}.verified_at"] = 'A reviewed exception requires a verification date.';
            }
        }

        return $errors;
    }

    public function validationErrors(array $weekly, array $exceptions): array
    {
        $errors = [];
        foreach (['weekly_hours' => $weekly, 'date_exceptions' => $exceptions] as $key => $rows) {
            $scope = $key === 'weekly_hours' ? 'day_of_week' : 'exception_date';
            foreach (collect($rows)->groupBy($scope) as $group) {
                if ($group->count() > 8) {
                    $errors[$key] = 'Use at most eight intervals for each weekday or date.';
                }
                if ($group->count() > 1 && $group->contains(fn ($row) => ! empty($row['is_closed']) || ! empty($row['is_all_day']))) {
                    $errors[$key] = 'A closed or all-day rule must be the only rule for that weekday or date.';
                }
            }
            foreach ($rows as $index => $row) {
                $closed = ! empty($row['is_closed']);
                $allDay = ! empty($row['is_all_day']);
                $overnight = ! empty($row['closes_next_day']);
                $opens = $row['opens_at'] ?? null;
                $closes = $row['closes_at'] ?? null;
                if ($closed || $allDay) {
                    if (($closed && $allDay) || $opens !== null || $closes !== null || $overnight) {
                        $errors["{$key}.{$index}.opens_at"] = 'Closed/all-day rules must have empty times and no overnight flag.';
                    }
                } elseif (! is_string($opens) || ! is_string($closes) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $opens) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $closes)) {
                    $errors["{$key}.{$index}.opens_at"] = 'An open interval requires opening and closing times in HH:MM format.';
                } elseif ((! $overnight && $closes <= $opens) || ($overnight && $closes >= $opens)) {
                    $errors["{$key}.{$index}.closes_at"] = 'Closing must follow opening; overnight closing must be earlier on the next day. Use all-day for 24 hours.';
                }
            }
        }
        if ($errors) {
            return $errors;
        }
        $windows = [];
        foreach ($weekly as $row) {
            foreach ($this->interval($row, (int) $row['day_of_week'] * 1440) as $interval) {
                $windows[] = $interval;
                $windows[] = [$interval[0] - 10080, $interval[1] - 10080];
            }
        }
        if ($this->overlaps($windows)) {
            $errors['weekly_hours'] = 'Weekly intervals overlap, including an overnight interval from the previous weekday.';
        }
        $dates = [];
        foreach ($exceptions as $row) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $row['exception_date'], 'UTC');
            foreach ([-1, 0, 1] as $offset) {
                $dates[$day->addDays($offset)->format('Y-m-d')] = true;
            }
        }
        foreach (array_keys($dates) as $date) {
            if ($this->overlaps($this->civilWindows($weekly, $exceptions, $date))) {
                $errors['date_exceptions'] = 'A special-date interval overlaps another interval or an overnight carry into the following date.';
                break;
            }
        }

        return $errors;
    }

    private function interval(array $row, int $offset = 0): array
    {
        if (! empty($row['is_closed'])) {
            return [];
        }
        if (! empty($row['is_all_day'])) {
            return [[$offset, $offset + 1440]];
        }
        if (empty($row['opens_at']) || empty($row['closes_at'])) {
            return [];
        }
        $minutes = fn ($time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return [[$offset + $minutes($row['opens_at']), $offset + $minutes($row['closes_at']) + (! empty($row['closes_next_day']) ? 1440 : 0)]];
    }

    private function overlaps(array $windows): bool
    {
        usort($windows, fn ($a, $b) => $a[0] <=> $b[0]);
        $end = PHP_INT_MIN;
        foreach ($windows as [$start, $close]) {
            if ($start < $end) {
                return true;
            }
            $end = max($end, $close);
        }

        return false;
    }

    private function civilWindows(array $weekly, array $exceptions, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
        $exceptionRows = array_values(array_filter($exceptions, fn ($row) => $row['exception_date'] === $date));
        $windows = [];
        // A date exception replaces the entire civil date, including previous-night spill.
        foreach ($exceptionRows ? [0] : [-1, 0] as $offset) {
            $anchor = $day->addDays($offset);
            $rows = array_values(array_filter($exceptions, fn ($row) => $row['exception_date'] === $anchor->format('Y-m-d')));
            if (! $rows) {
                $rows = array_values(array_filter($weekly, fn ($row) => (int) $row['day_of_week'] === $anchor->dayOfWeek));
            }
            foreach ($rows as $row) {
                foreach ($this->interval($row, $offset * 1440) as [$start, $end]) {
                    $start = max(0, $start);
                    $end = min(1440, $end);
                    if ($end > $start) {
                        $windows[] = [$start, $end];
                    }
                }
            }
        }
        usort($windows, fn ($a, $b) => $a[0] <=> $b[0]);

        return $windows;
    }

    public function forDate(Attraction $place, string $date): array
    {
        return $this->forDates($place, [$date])[$date];
    }

    /** @param list<string> $dates Attraction-local calendar dates. */
    public function forDates(Attraction $place, array $dates): array
    {
        [$weekly, $exceptions] = $this->rows($place);
        if ($place->hours_status !== 'reviewed' || ! filled($place->hours_source_notes) || $place->hours_verified_at === null
            || collect($exceptions)->contains(fn ($row) => empty($row['verified_at'])) || ! in_array($place->hours_timezone, timezone_identifiers_list(), true)
            || ! $this->completeWeek($weekly) || $this->validationErrors($weekly, $exceptions)) {
            return array_fill_keys($dates, ['status' => 'unknown', 'timezone' => $place->hours_timezone, 'windows' => [], 'message' => 'Reviewed structured hours are incomplete; availability is unknown.']);
        }
        $results = [];
        foreach ($dates as $date) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $place->hours_timezone);
            $windows = array_map(function ($window) use ($day) {
                // Calendar wall times, not elapsed minutes, retain local DST semantics.
                $local = fn ($minutes) => $minutes === 1440 ? $day->addDay()->startOfDay() : $day->setTime(intdiv($minutes, 60), $minutes % 60);

                return ['opens_at' => $local($window[0])->toIso8601String(), 'closes_at' => $local($window[1])->toIso8601String()];
            }, $this->civilWindows($weekly, $exceptions, $date));
            $results[$date] = ['status' => $windows ? 'open' : 'closed', 'timezone' => $place->hours_timezone, 'windows' => $windows, 'message' => $windows ? 'Reviewed local opening windows.' : 'Explicitly closed on this date.'];
        }

        return $results;
    }
}
