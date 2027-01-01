<?php

namespace App\Support;

/** "45 min", "2 hr" or "6 hr 15 min". For display only: saved times and calculations keep their minutes. */
final class Duration
{
    /**
     * Most durations are estimates, so from one hour up they are rounded to 5 minutes.
     * Pass false where the exact minutes matter. Keep in step with resources/js/duration.js.
     */
    public static function text(float|int|string|null $minutes, bool $rounded = true): string
    {
        $minutes = (int) round((float) $minutes);
        if ($minutes < 60) {
            return $minutes.' min';
        }
        if ($rounded) {
            $minutes = (int) round($minutes / 5) * 5;
        }
        $rest = $minutes % 60;

        return intdiv($minutes, 60).' hr'.($rest ? ' '.$rest.' min' : '');
    }
}
