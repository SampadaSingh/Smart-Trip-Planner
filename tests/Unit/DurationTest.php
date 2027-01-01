<?php

namespace Tests\Unit;

use App\Support\Duration;
use PHPUnit\Framework\TestCase;

class DurationTest extends TestCase
{
    public function test_minutes_are_shown_as_rounded_hours_and_minutes(): void
    {
        $shown = ['0' => '0 min', '45.4' => '45 min', '59.6' => '1 hr', '62' => '1 hr', '120' => '2 hr', '375.00' => '6 hr 15 min', '718' => '12 hr', '811' => '13 hr 30 min'];
        foreach ($shown as $minutes => $text) {
            $this->assertSame($text, Duration::text($minutes));
        }
        $this->assertSame('13 hr 31 min', Duration::text(811, false));
    }
}
