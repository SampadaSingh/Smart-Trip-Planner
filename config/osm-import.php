<?php

return [
    'max_record_bytes' => 2 * 1024 * 1024,
    'max_batch_bytes' => 4 * 1024 * 1024,
    'max_geometry_points' => 20000,
    'error_sample_limit' => 50,
    // First match wins. Road and footpath ways are deliberately not selectors.
    'categories' => [
        'cities' => ['name' => 'Cities and towns', 'match' => ['place' => ['city', 'town']]],
        'villages' => ['name' => 'Villages and settlements', 'match' => ['place' => ['village', 'hamlet', 'isolated_dwelling']]],
        'trekking' => ['name' => 'Trekking destinations', 'match' => ['tourism' => ['alpine_hut', 'wilderness_hut', 'camp_site'], 'mountain_pass' => ['yes'], 'highway' => ['trailhead'], 'information' => ['guidepost', 'route_marker'], 'natural' => ['saddle']]],
        'accommodation' => ['name' => 'Accommodation', 'match' => ['tourism' => ['hotel', 'motel', 'hostel', 'guest_house', 'chalet', 'apartment'], 'leisure' => ['resort']]],
        'restaurants' => ['name' => 'Restaurants', 'match' => ['amenity' => ['restaurant', 'fast_food', 'food_court']]],
        'cafes' => ['name' => 'Cafés', 'match' => ['amenity' => ['cafe']]],
        'museums' => ['name' => 'Museums', 'match' => ['tourism' => ['museum', 'gallery']]],
        'religious' => ['name' => 'Religious sites', 'match' => ['amenity' => ['place_of_worship', 'monastery'], 'building' => ['temple', 'shrine', 'monastery']]],
        'historic' => ['name' => 'Historical sites', 'match' => ['historic' => ['*']]],
        'nature' => ['name' => 'Natural attractions', 'match' => ['natural' => ['peak', 'waterfall', 'cave_entrance', 'beach', 'spring', 'water', 'glacier']]],
        'parks' => ['name' => 'Parks and gardens', 'match' => ['leisure' => ['park', 'garden', 'nature_reserve']]],
        'viewpoints' => ['name' => 'Viewpoints', 'match' => ['tourism' => ['viewpoint']]],
        'attractions' => ['name' => 'Tourist attractions', 'match' => ['tourism' => ['attraction', 'zoo', 'theme_park']]],
        'transportation' => ['name' => 'Transportation', 'match' => ['amenity' => ['bus_station', 'ferry_terminal', 'taxi'], 'aeroway' => ['aerodrome', 'terminal'], 'railway' => ['station', 'halt'], 'public_transport' => ['station', 'platform', 'stop_position'], 'highway' => ['bus_stop']]],
        'shopping' => ['name' => 'Shopping', 'match' => ['shop' => ['mall', 'department_store', 'supermarket', 'convenience', 'outdoor', 'sports', 'gift'], 'amenity' => ['marketplace']]],
        'healthcare' => ['name' => 'Healthcare', 'match' => ['amenity' => ['hospital', 'clinic', 'pharmacy', 'doctors'], 'healthcare' => ['hospital', 'clinic', 'doctor']]],
        'financial' => ['name' => 'Financial services', 'match' => ['amenity' => ['bank', 'atm', 'bureau_de_change']]],
    ],
];
