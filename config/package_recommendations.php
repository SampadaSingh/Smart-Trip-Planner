<?php

/*
 * Ranking of published travel packages for one traveller. Separate from itinerary generation: nothing here is
 * read by the planner. See docs/SCRAPED_PACKAGE_RECOMMENDATIONS.md.
 */
return [
    // Currencies a visitor can view prices in. The first is the default.
    'display_currencies' => ['USD', 'NPR', 'INR', 'EUR', 'GBP', 'AUD', 'CAD', 'CNY', 'JPY'],

    'limit' => 9, // recommended cards shown first (6 to 12)
    'per_group' => 3, // variety: at most this many cards from one region, or of one type when nothing matches strongly, while others are available
    'cache_minutes' => 1440,

    // Relative weights. A factor the traveller gives no signal for is left out, so it never counts for or against.
    'weights' => ['interest' => 0.35, 'destination' => 0.20, 'duration' => 0.15, 'history' => 0.10, 'budget' => 0.10, 'pace' => 0.10],
    'saved_bonus' => 0.10,
    'popularity_bonus' => 0.05,
    // Below this score a package is no strong match and is ordered by popularity after the strong ones.
    'strong_match' => 0.45,
    // Share of a package that must be about an interest before it "matches" that interest.
    'interest_threshold' => 0.3,

    // Packages state a difficulty, not a pace.
    'pace' => ['easy' => 'relaxed', 'moderate' => 'balanced', 'hard' => 'packed'],
    'durations' => ['1-3' => [1, 3], '4-7' => [4, 7], '8-14' => [8, 14], '15-21' => [15, 21], '22-plus' => [22, null]],

    // Towns the traveller may plan for, inside the wider regions packages name.
    'region_places' => [
        'Kathmandu Valley' => ['Kathmandu', 'Lalitpur', 'Bhaktapur', 'Kirtipur', 'Changunarayan'],
        'Chitwan National Park' => ['Bharatpur', 'Ratnanagar', 'Chitwan'],
        'Mustang Region' => ['Lo Manthang', 'Jomsom', 'Mustang'],
        'Bardia National Park' => ['Gulariya', 'Bardiya', 'Bardia'],
    ],

    // Interest tag slug => share implied by the package type.
    'type_interests' => [
        'trek' => ['trekking-and-hiking' => 1.0, 'nature-and-scenery' => 0.7, 'adventure-and-thrill' => 0.25],
        'expedition' => ['adventure-and-thrill' => 1.0, 'trekking-and-hiking' => 0.6, 'camping-and-outdoor-activities' => 0.6],
        'cultural_tour' => ['cultural-heritage' => 1.0, 'history-and-architecture' => 0.6],
        'tour' => [],
    ],
    // Interest tag slug => words that show a day is about it. Matched as whole words in the day's title, route and text.
    'interest_words' => [
        'garden-design' => ['garden', 'gardens'],
        'cultural-heritage' => ['heritage', 'culture', 'cultural', 'durbar square', 'old town', 'museum', 'newar', 'unesco'],
        'nature-and-scenery' => ['forest', 'valley', 'waterfall', 'viewpoint', 'sunrise', 'scenery', 'rhododendron', 'panorama', 'nature'],
        'adventure-and-thrill' => ['rafting', 'paragliding', 'bungee', 'zipline', 'climbing', 'canyoning', 'mountain bike', 'motorbike'],
        'trekking-and-hiking' => ['trek', 'hike', 'hiking', 'trail', 'walk to'],
        'wildlife-and-safari' => ['safari', 'wildlife', 'rhino', 'tiger', 'jungle', 'bird watching', 'birdwatching', 'elephant'],
        'food-and-culinary' => ['cooking', 'food tour', 'tasting', 'cuisine', 'street food', 'culinary'],
        'history-and-architecture' => ['palace', 'durbar square', 'architecture', 'historic', 'history', 'fort', 'medieval', 'ancient'],
        'spiritual-pilgrimage' => ['temple', 'monastery', 'stupa', 'pilgrimage', 'pilgrims', 'gompa', 'shrine', 'prayer'],
        'photography' => ['photography', 'photograph', 'photographs', 'photo'],
        'lakes-and-boating' => ['lake', 'boat', 'boating', 'rafting', 'kayak', 'kayaking'],
        'relaxation-and-wellness' => ['yoga', 'meditation', 'spa', 'wellness', 'hot spring', 'hot springs', 'massage', 'retreat'],
        'shopping-and-local-markets' => ['market', 'markets', 'bazaar', 'shopping', 'handicraft', 'handicrafts'],
        'rural-and-village-tourism' => ['homestay', 'village life', 'village walk', 'farm', 'farming', 'community'],
        'festivals-and-events' => ['festival', 'festivals', 'tiji', 'mani rimdu', 'jatra', 'dashain'],
        'camping-and-outdoor-activities' => ['camping', 'tent', 'tents', 'tented', 'campfire'],
    ],
];
