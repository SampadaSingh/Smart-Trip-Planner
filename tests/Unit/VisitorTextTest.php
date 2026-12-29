<?php

namespace Tests\Unit;

use App\Support\VisitorText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisitorTextTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_only_text_about_the_place_is_kept(string $stored, ?string $shown): void
    {
        $this->assertSame($shown, VisitorText::clean($stored, 'Sarangkot'));
    }

    public static function texts(): array
    {
        return [
            'demo note' => ['Not assessed. Demo assumption for a student project (2026-12-22): not checked against any source.', null],
            'check date' => ['A quiet lake. Opening schedule verified as of 2026-12-22.', 'A quiet lake.'],
            'planning note' => ['Historic garden. The planning estimate uses the non-Nepali ticket price.', 'Historic garden.'],
            'map editor note' => ['alt_name = Yangri Kharka ?', null],
            'only the name' => ['Sarangkot', null],
            'only a phone number' => ['+977 985-7650097,', null],
            'hashtag' => ['Markets all around #qikpikmp2', 'Markets all around'],
            'history stays' => ['Built in 1744 by Prithvi Narayan Shah. Visited by many pilgrims.', 'Built in 1744 by Prithvi Narayan Shah. Visited by many pilgrims.'],
            'viewpoint stays' => ['Views to Annapurna II (7937 m) from house no. 2.', 'Views to Annapurna II (7937 m) from house no. 2.'],
        ];
    }
}
