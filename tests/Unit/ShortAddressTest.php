<?php

namespace Tests\Unit;

use App\Support\ShortAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShortAddressTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'mixed English and Nepali' => ['Kalanki, कलंकी, Kathmandu-14, Kathmandu Metropolitan City, Kathmandu District, Bagmati Province, 44614, Nepal.', 'Kalanki, Kathmandu'],
            'ward before municipality' => ['Balkhu, Ring Road, Balkhu, Kathmandu-14, Kathmandu Metropolitan City, Kathmandu, Bagmati Province, 44618, Nepal', 'Balkhu, Kathmandu'],
            'Nepali only' => ['कलंकी, काठमाडौं-१४, काठमाडौं महानगरपालिका, काठमाडौँ जिल्ला, बागमती प्रदेश, ४४६१४, नेपाल', 'कलंकी, काठमाडौं'],
            'rural municipality' => ['Ghandruk, Annapurna Rural Municipality, Kaski District, Gandaki Province, Nepal', 'Ghandruk, Annapurna'],
            'district only' => ['Jomsom Airport, Airport Road, Jomsom, Mustang District, Gandaki Province, Nepal', 'Jomsom Airport, Mustang'],
            'ward only' => ['Lakeside, Baidam, Pokhara-06, Gandaki Province, 33700, Nepal', 'Lakeside, Pokhara'],
            'house number' => ['12, Durbar Marg, Kathmandu-01, Kathmandu Metropolitan City, Nepal', '12 Durbar Marg, Kathmandu'],
            'locality repeats the name' => ['Kathmandu, Kathmandu Metropolitan City, Kathmandu District, Bagmati Province, Nepal', 'Kathmandu'],
            'no locality information' => ['Old Bazaar, Ward Office Lane, Myagdi', 'Old Bazaar, Myagdi'],
            'already short' => ['Thamel, Kathmandu', 'Thamel, Kathmandu'],
            'free text' => ['Hotel entrance', 'Hotel entrance'],
            'country only' => ['Nepal', 'Nepal'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_it_shortens_addresses(string $full, string $short): void
    {
        $this->assertSame($short, ShortAddress::from($full));
    }

    public function test_it_shortens_addresses_inside_longer_labels_only(): void
    {
        $full = 'Kalanki, Kathmandu-14, Kathmandu Metropolitan City, Nepal';

        $this->assertSame('Transport estimate: Kalanki, Kathmandu → Garden, East Wing',
            ShortAddress::within("Transport estimate: {$full} → Garden, East Wing", [$full, null]));
        $this->assertNull(ShortAddress::within(null, [$full]));
        $this->assertNull(ShortAddress::from(null));
    }
}
