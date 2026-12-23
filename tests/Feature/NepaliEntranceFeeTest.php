<?php

namespace Tests\Feature;

use App\Models\Attraction;
use Tests\TestCase;

class NepaliEntranceFeeTest extends TestCase
{
    public function test_the_nepali_ticket_is_used_only_for_nepali_travellers(): void
    {
        $place = new Attraction(['entrance_fee' => '400.00', 'nepali_entrance_fee' => '150.00']);

        $this->assertSame('150.00', $place->feeFor('nepali'));
        $this->assertSame('400.00', $place->feeFor('foreigner'));
        $this->assertSame('400.00', $place->feeFor(null));

        // With no nationality, a price that differs is not displayed.
        $this->assertNull($place->displayFee(null));
        $this->assertSame('150.00', $place->displayFee('nepali'));

        // A free Nepali ticket stays free, and a missing one falls back to the standard ticket.
        $place->nepali_entrance_fee = 0;
        $this->assertSame('0.00', $place->feeFor('nepali'));
        $place->nepali_entrance_fee = null;
        $this->assertSame('400.00', $place->feeFor('nepali'));
    }
}
