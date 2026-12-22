<?php

namespace Database\Seeders;

use App\Models\InterestTag;
use Illuminate\Database\Seeder;

/** Interests travelers can choose in their profile and trip form. Safe to rerun: existing tags are left as they are. */
class InterestTagSeeder extends Seeder
{
    /** Slugs already used by the place import commands are reused, so places they add link to these interests. */
    public const INTERESTS = [
        'cultural-heritage' => 'Culture & Heritage',
        'nature-and-scenery' => 'Nature & Scenery',
        'adventure-and-thrill' => 'Adventure & Thrill',
        'trekking-and-hiking' => 'Trekking & Hiking',
        'wildlife-and-safari' => 'Wildlife & Safari',
        'food-and-culinary' => 'Food & Culinary',
        'history-and-architecture' => 'History & Architecture',
        'spiritual-pilgrimage' => 'Spiritual & Religious',
        'photography' => 'Photography',
        'lakes-and-boating' => 'Lakes & Water Activities',
        'relaxation-and-wellness' => 'Relaxation & Wellness',
        'shopping-and-local-markets' => 'Shopping & Local Markets',
        'rural-and-village-tourism' => 'Rural & Village Tourism',
        'festivals-and-events' => 'Festivals & Events',
        'camping-and-outdoor-activities' => 'Camping & Outdoor Activities',
    ];

    public function run(): void
    {
        foreach (self::INTERESTS as $slug => $name) {
            InterestTag::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
        }
    }
}
