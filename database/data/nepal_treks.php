<?php

/*
 * Nepal trekking and hiking routes for `php artisan catalog:import-treks`.
 *
 * Stage plans, walking times and altitudes are typical figures from commonly published itineraries.
 * They are NOT reviewed: routes are imported as `imported` and every plan says so. Stop coordinates are
 * hints only; the importer replaces them with the matching OpenStreetMap place found nearby.
 *
 * stops:  name => [latitude, longitude, [alternative OSM names...]]
 * stages: [day, from, to, walking minutes, overnight altitude m, highest point m|null, mode (walk|jeep|flight|rest), note|null]
 */

return [
    [
        'name' => 'Ghorepani Poon Hill Trek', 'slug' => 'ghorepani-poon-hill', 'type' => 'trek', 'region' => 'Annapurna', 'destination' => 'Pokhara',
        'difficulty' => 'easy', 'season' => 'Best October–November and March–April; rhododendrons bloom in spring.',
        'permits' => 'Annapurna Conservation Area Permit (ACAP) and TIMS card.',
        'access' => 'About 1.5 hours by road from Pokhara to Nayapul; return from Ghandruk by jeep.',
        'description' => 'A short loop through Gurung and Magar villages to the Poon Hill sunrise viewpoint over Dhaulagiri and Annapurna South.',
        'stops' => [
            'Nayapul' => [28.2735, 83.6970, ['Naya Pul']], 'Tikhedhunga' => [28.3380, 83.7270, ['Tikhe Dhunga', 'Tirkhedhunga']],
            'Ghorepani' => [28.4006, 83.7003, ['Ghorepani Deurali']], 'Tadapani' => [28.3966, 83.7545, []], 'Ghandruk' => [28.3764, 83.8067, ['Ghandrung']],
        ],
        'stages' => [
            [1, 'Nayapul', 'Tikhedhunga', 240, 1540, null, 'walk', null],
            [2, 'Tikhedhunga', 'Ghorepani', 390, 2860, null, 'walk', 'Steep stone stairs through Ulleri.'],
            [3, 'Ghorepani', 'Tadapani', 360, 2630, 3210, 'walk', 'Pre-dawn climb to Poon Hill (3,210 m) for sunrise, then east through rhododendron forest.'],
            [4, 'Tadapani', 'Ghandruk', 180, 1940, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Annapurna Base Camp Trek', 'slug' => 'annapurna-base-camp', 'type' => 'trek', 'region' => 'Annapurna', 'destination' => 'Pokhara',
        'difficulty' => 'moderate', 'season' => 'Best October–November and March–May. Avalanche risk above Deurali after heavy snow.',
        'permits' => 'Annapurna Conservation Area Permit (ACAP) and TIMS card.',
        'access' => 'Road from Pokhara to Nayapul (about 1.5 hours); many shorten day 1 by jeep to Ghandruk.',
        'description' => 'Up the Modi Khola gorge into the Annapurna Sanctuary, a high amphitheatre ringed by Annapurna I, Machhapuchhre and Hiunchuli.',
        'stops' => [
            'Nayapul' => [28.2735, 83.6970, ['Naya Pul']], 'Ghandruk' => [28.3764, 83.8067, ['Ghandrung']], 'Chhomrong' => [28.4167, 83.8167, ['Chomrong']],
            'Bamboo' => [28.4568, 83.8336, []], 'Deurali' => [28.4925, 83.8586, ['Himalaya Deurali']],
            'Annapurna Base Camp' => [28.5308, 83.8781, ['ABC', 'Annapurna Sanctuary']], 'Jhinu Danda' => [28.3978, 83.8239, ['Jhinu']],
        ],
        'stages' => [
            [1, 'Nayapul', 'Ghandruk', 300, 1940, null, 'walk', null],
            [2, 'Ghandruk', 'Chhomrong', 300, 2170, 2340, 'walk', 'Over Komrong Danda, then down to the Kimrong Khola and up to Chhomrong.'],
            [3, 'Chhomrong', 'Bamboo', 300, 2310, null, 'walk', 'Long stone staircase down to the river and up to Sinuwa.'],
            [4, 'Bamboo', 'Deurali', 300, 3230, null, 'walk', null],
            [5, 'Deurali', 'Annapurna Base Camp', 270, 4130, 4130, 'walk', 'Via Machhapuchhre Base Camp (3,700 m). Watch for altitude symptoms.'],
            [6, 'Annapurna Base Camp', 'Bamboo', 390, 2310, null, 'walk', null],
            [7, 'Bamboo', 'Jhinu Danda', 300, 1780, null, 'walk', 'Natural hot springs 20 minutes below Jhinu.'],
            [8, 'Jhinu Danda', 'Nayapul', 300, 1070, null, 'walk', 'Many walk to Siwai or Kyumi and take a jeep.'],
        ],
    ],
    [
        'name' => 'Annapurna Circuit (Chame to Jomsom)', 'slug' => 'annapurna-circuit', 'type' => 'trek', 'region' => 'Annapurna', 'destination' => 'Besisahar',
        'difficulty' => 'hard', 'season' => 'Best October–November and March–April. Thorong La can close after snowfall.',
        'permits' => 'Annapurna Conservation Area Permit (ACAP) and TIMS card.',
        'access' => 'Kathmandu or Pokhara to Besisahar by bus, then jeep to Chame. Return from Jomsom by flight or bus to Pokhara.',
        'description' => 'The classic high crossing of Thorong La (5,416 m) from the Manang valley to the pilgrimage town of Muktinath.',
        'stops' => [
            'Besisahar' => [28.2316, 84.3786, []], 'Chame' => [28.5517, 84.2400, []], 'Pisang' => [28.6106, 84.1406, ['Upper Pisang', 'Lower Pisang']],
            'Manang' => [28.6667, 84.0167, []], 'Yak Kharka' => [28.7063, 83.9886, ['Yak kharka']], 'Thorong Phedi' => [28.7631, 83.9446, ['Thorung Phedi']],
            'Muktinath' => [28.8167, 83.8717, ['Ranipauwa']], 'Jomsom' => [28.7804, 83.7233, []],
        ],
        'stages' => [
            [1, 'Besisahar', 'Chame', 420, 2670, null, 'jeep', 'Rough jeep road up the Marsyangdi valley.'],
            [2, 'Chame', 'Pisang', 330, 3200, null, 'walk', 'Past the Paungda Danda rock face.'],
            [3, 'Pisang', 'Manang', 360, 3540, null, 'walk', 'Lower route via Humde, or the higher route via Ghyaru and Ngawal for better views.'],
            [4, 'Manang', 'Manang', 0, 3540, 3900, 'rest', 'Acclimatisation day: short hike to Gangapurna Lake or the Praken Gompa and sleep low.'],
            [5, 'Manang', 'Yak Kharka', 240, 4018, null, 'walk', null],
            [6, 'Yak Kharka', 'Thorong Phedi', 210, 4450, null, 'walk', 'Short day to rest before the pass.'],
            [7, 'Thorong Phedi', 'Muktinath', 480, 3760, 5416, 'walk', 'Thorong La (5,416 m): start before dawn; turn back if anyone shows altitude symptoms.'],
            [8, 'Muktinath', 'Jomsom', 300, 2720, null, 'walk', 'Down the Kali Gandaki via Kagbeni; jeeps also run.'],
        ],
    ],
    [
        'name' => 'Everest Base Camp Trek', 'slug' => 'everest-base-camp', 'type' => 'trek', 'region' => 'Khumbu (Everest)', 'destination' => 'Namche Bazaar',
        'difficulty' => 'hard', 'season' => 'Best October–November and March–May. Lukla flights are often delayed by weather; keep spare days.',
        'permits' => 'Sagarmatha National Park entry permit and the Khumbu Pasang Lhamu Rural Municipality permit.',
        'access' => 'Flight Kathmandu (or Ramechhap/Manthali) to Lukla, about 35 minutes.',
        'description' => 'Through Sherpa villages and the Tengboche monastery to the foot of the Khumbu Icefall, with Kala Patthar views of Everest.',
        'stops' => [
            'Lukla' => [27.6870, 86.7314, []], 'Phakding' => [27.7399, 86.7131, []], 'Namche Bazaar' => [27.8048, 86.7107, ['Namche']],
            'Tengboche' => [27.8361, 86.7644, ['Tengboche Monastery', 'Thyangboche']], 'Dingboche' => [27.8925, 86.8311, []],
            'Lobuche' => [27.9483, 86.8103, ['Lobuje']], 'Gorak Shep' => [27.9806, 86.8289, ['Gorakshep']], 'Pheriche' => [27.8950, 86.8194, []],
        ],
        'stages' => [
            [1, 'Lukla', 'Phakding', 180, 2610, 2860, 'walk', 'After the morning flight from Kathmandu to Lukla.'],
            [2, 'Phakding', 'Namche Bazaar', 360, 3440, null, 'walk', 'Enter Sagarmatha National Park at Monjo; steep climb from the Hillary Bridge.'],
            [3, 'Namche Bazaar', 'Namche Bazaar', 0, 3440, 3880, 'rest', 'Acclimatisation day: hike to the Everest View Hotel or Khumjung and sleep in Namche.'],
            [4, 'Namche Bazaar', 'Tengboche', 330, 3860, null, 'walk', null],
            [5, 'Tengboche', 'Dingboche', 330, 4410, null, 'walk', null],
            [6, 'Dingboche', 'Dingboche', 0, 4410, 5080, 'rest', 'Acclimatisation day: hike up Nangkartshang Peak and sleep in Dingboche.'],
            [7, 'Dingboche', 'Lobuche', 330, 4940, null, 'walk', 'Past the climbers\' memorials at Thukla.'],
            [8, 'Lobuche', 'Gorak Shep', 420, 5164, 5364, 'walk', 'Continue to Everest Base Camp (5,364 m) and return to Gorak Shep.'],
            [9, 'Gorak Shep', 'Pheriche', 420, 4371, 5545, 'walk', 'Sunrise climb of Kala Patthar (5,545 m), then descend.'],
            [10, 'Pheriche', 'Namche Bazaar', 420, 3440, null, 'walk', null],
            [11, 'Namche Bazaar', 'Lukla', 420, 2860, null, 'walk', 'Fly back to Kathmandu the next morning, weather permitting.'],
        ],
    ],
    [
        'name' => 'Gokyo Lakes and Gokyo Ri Trek', 'slug' => 'gokyo-lakes', 'type' => 'trek', 'region' => 'Khumbu (Everest)', 'destination' => 'Namche Bazaar',
        'difficulty' => 'hard', 'season' => 'Best October–November and March–May. Lukla flights are often delayed by weather; keep spare days.',
        'permits' => 'Sagarmatha National Park entry permit and the Khumbu Pasang Lhamu Rural Municipality permit.',
        'access' => 'Flight Kathmandu (or Ramechhap/Manthali) to Lukla, about 35 minutes.',
        'description' => 'Up the Dudh Koshi valley west of Everest to the turquoise Gokyo lakes beside the Ngozumpa glacier, with a dawn climb of Gokyo Ri.',
        'stops' => [
            'Lukla' => [27.6870, 86.7314, []], 'Phakding' => [27.7399, 86.7131, []], 'Namche Bazaar' => [27.8048, 86.7107, ['Namche']],
            'Dole' => [27.8714, 86.7324, ['Dhole']], 'Machhermo' => [27.9003, 86.7135, ['Machermo']], 'Gokyo' => [27.9530, 86.6946, ['Gokyo Village']],
        ],
        'stages' => [
            [1, 'Lukla', 'Phakding', 180, 2610, 2860, 'walk', 'After the morning flight from Kathmandu to Lukla.'],
            [2, 'Phakding', 'Namche Bazaar', 360, 3440, null, 'walk', 'Enter Sagarmatha National Park at Monjo; steep climb from the Hillary Bridge.'],
            [3, 'Namche Bazaar', 'Namche Bazaar', 0, 3440, 3880, 'rest', 'Acclimatisation day: hike to the Everest View Hotel or Khumjung and sleep in Namche.'],
            [4, 'Namche Bazaar', 'Dole', 360, 4040, null, 'walk', 'Over the Mong La ridge, down to the Dudh Koshi at Phortse Thanga and up through rhododendron forest.'],
            [5, 'Dole', 'Machhermo', 240, 4470, null, 'walk', 'A short day to help acclimatisation.'],
            [6, 'Machhermo', 'Gokyo', 270, 4790, null, 'walk', 'Past the first and second Gokyo lakes to the third lake.'],
            [7, 'Gokyo', 'Gokyo', 0, 4790, 5357, 'rest', 'Dawn climb of Gokyo Ri (5,357 m) for Everest and Cho Oyu views, then rest in Gokyo.'],
            [8, 'Gokyo', 'Dole', 360, 4040, null, 'walk', null],
            [9, 'Dole', 'Namche Bazaar', 330, 3440, null, 'walk', null],
            [10, 'Namche Bazaar', 'Lukla', 420, 2860, null, 'walk', 'Fly back to Kathmandu the next morning, weather permitting.'],
        ],
    ],
    [
        'name' => 'Langtang Valley Trek', 'slug' => 'langtang-valley', 'type' => 'trek', 'region' => 'Langtang', 'destination' => 'Kathmandu',
        'difficulty' => 'moderate', 'season' => 'Best October–November and March–May.',
        'permits' => 'Langtang National Park entry permit and TIMS card.',
        'access' => 'Kathmandu to Syabrubesi by bus or jeep, about 7–8 hours.',
        'description' => 'A glacier valley close to Kathmandu, through Tamang villages to the Kyanjin Gompa monastery and yak pastures.',
        'stops' => [
            'Kathmandu' => [27.7172, 85.3240, []], 'Syabrubesi' => [28.1611, 85.3478, ['Syabru Besi']], 'Lama Hotel' => [28.1647, 85.4294, []],
            'Langtang' => [28.2117, 85.5303, ['Langtang Village']], 'Kyanjin Gompa' => [28.2114, 85.5631, ['Kyanjin', 'Kyangjin Gompa']],
        ],
        'stages' => [
            [1, 'Kathmandu', 'Syabrubesi', 450, 1460, null, 'jeep', 'Mountain road via Dhunche.'],
            [2, 'Syabrubesi', 'Lama Hotel', 360, 2470, null, 'walk', null],
            [3, 'Lama Hotel', 'Langtang', 360, 3430, null, 'walk', 'Rebuilt village after the 2015 earthquake.'],
            [4, 'Langtang', 'Kyanjin Gompa', 180, 3870, null, 'walk', null],
            [5, 'Kyanjin Gompa', 'Kyanjin Gompa', 0, 3870, 4984, 'rest', 'Optional climb of Kyanjin Ri (4,773 m) or Tserko Ri (4,984 m).'],
            [6, 'Kyanjin Gompa', 'Lama Hotel', 360, 2470, null, 'walk', null],
            [7, 'Lama Hotel', 'Syabrubesi', 300, 1460, null, 'walk', 'Drive back to Kathmandu the next day.'],
        ],
    ],
    [
        'name' => 'Mardi Himal Trek', 'slug' => 'mardi-himal', 'type' => 'trek', 'region' => 'Annapurna', 'destination' => 'Pokhara',
        'difficulty' => 'moderate', 'season' => 'Best October–November and March–April.',
        'permits' => 'Annapurna Conservation Area Permit (ACAP) and TIMS card.',
        'access' => 'About 1 hour by road from Pokhara to Kande.',
        'description' => 'A ridge trek through cloud forest to close views of Machhapuchhre (Fishtail) and Mardi Himal.',
        'stops' => [
            'Kande' => [28.2740, 83.8590, []], 'Forest Camp' => [28.3167, 83.8833, ['Kokar Forest Camp']], 'High Camp' => [28.3740, 83.8890, ['Mardi Himal High Camp']],
            'Low Camp' => [28.3428, 83.8853, ['Mardi Himal Low Camp']], 'Siding' => [28.3470, 83.9240, []],
        ],
        'stages' => [
            [1, 'Kande', 'Forest Camp', 360, 2520, null, 'walk', 'Via Australian Camp and Pothana.'],
            [2, 'Forest Camp', 'High Camp', 360, 3580, null, 'walk', 'Via Low Camp and Badal Danda.'],
            [3, 'High Camp', 'Low Camp', 420, 2970, 4500, 'walk', 'Early climb to the Mardi Himal Base Camp viewpoint (about 4,500 m), then descend.'],
            [4, 'Low Camp', 'Siding', 240, 1750, null, 'walk', 'Jeeps run from Siding to Pokhara.'],
        ],
    ],
    [
        'name' => 'Manaslu Circuit Trek', 'slug' => 'manaslu-circuit', 'type' => 'trek', 'region' => 'Manaslu', 'destination' => 'Besisahar',
        'difficulty' => 'hard', 'season' => 'Best October–November and March–May.',
        'permits' => 'Manaslu Restricted Area Permit (licensed guide and at least two trekkers required), MCAP and ACAP.',
        'access' => 'Kathmandu to Soti Khola by jeep, about 8 hours. Exit from Dharapani by jeep to Besisahar.',
        'description' => 'A remote circuit around the world\'s eighth-highest mountain, crossing the Larkya La (5,106 m).',
        'stops' => [
            'Soti Khola' => [28.2414, 84.8661, ['Sotikhola']], 'Machha Khola' => [28.2833, 84.8875, ['Machhakhola']], 'Jagat' => [28.3436, 84.8975, []],
            'Deng' => [28.4006, 84.8908, []], 'Namrung' => [28.5408, 84.7650, ['Namrung Village']], 'Samagaun' => [28.5856, 84.6367, ['Sama Gaun', 'Samagaon', 'Sama']],
            'Samdo' => [28.6553, 84.6172, []], 'Dharamsala' => [28.6800, 84.5800, ['Larke Phedi', 'Larkya Phedi']], 'Bimthang' => [28.6556, 84.4553, ['Bimtang']],
            'Dharapani' => [28.5233, 84.3622, []],
        ],
        'stages' => [
            [1, 'Soti Khola', 'Machha Khola', 360, 930, null, 'walk', 'After the drive from Kathmandu to Soti Khola.'],
            [2, 'Machha Khola', 'Jagat', 360, 1340, null, 'walk', 'Restricted-area checkpoint at Jagat.'],
            [3, 'Jagat', 'Deng', 360, 1860, null, 'walk', null],
            [4, 'Deng', 'Namrung', 360, 2630, null, 'walk', null],
            [5, 'Namrung', 'Samagaun', 360, 3530, null, 'walk', 'Via Lho, with views of Manaslu.'],
            [6, 'Samagaun', 'Samagaun', 0, 3530, 4400, 'rest', 'Acclimatisation day: hike towards Manaslu Base Camp or Birendra Lake.'],
            [7, 'Samagaun', 'Samdo', 180, 3860, null, 'walk', null],
            [8, 'Samdo', 'Dharamsala', 240, 4460, null, 'walk', null],
            [9, 'Dharamsala', 'Bimthang', 540, 3720, 5106, 'walk', 'Larkya La (5,106 m): long day; start before dawn.'],
            [10, 'Bimthang', 'Dharapani', 420, 1860, null, 'walk', 'Joins the Annapurna Circuit; jeeps to Besisahar.'],
        ],
    ],
    [
        'name' => 'Gosaikunda Lake Trek', 'slug' => 'gosaikunda', 'type' => 'trek', 'region' => 'Langtang', 'destination' => 'Kathmandu',
        'difficulty' => 'moderate', 'season' => 'Best October–November and March–May; pilgrims crowd the lake at Janai Purnima (August).',
        'permits' => 'Langtang National Park entry permit and TIMS card.',
        'access' => 'Kathmandu to Dhunche by bus or jeep, about 6–7 hours.',
        'description' => 'A steep climb to the sacred alpine lakes of Gosaikunda, important to Hindu and Buddhist pilgrims.',
        'stops' => [
            'Dhunche' => [28.1072, 85.2964, ['Dhunche Bazar']], 'Sing Gompa' => [28.1219, 85.3361, ['Chandanbari', 'Shin Gompa']],
            'Gosaikunda' => [28.0833, 85.4142, ['Gosainkunda', 'Gosaikunda Lake']],
        ],
        'stages' => [
            [1, 'Dhunche', 'Sing Gompa', 360, 3330, null, 'walk', 'Cheese factory and small monastery at Sing Gompa.'],
            [2, 'Sing Gompa', 'Gosaikunda', 300, 4380, null, 'walk', 'Via Laurebina; sleep at the lake.'],
            [3, 'Gosaikunda', 'Sing Gompa', 240, 3330, 4380, 'walk', 'Optional sunrise walk around the lakes before descending.'],
            [4, 'Sing Gompa', 'Dhunche', 240, 1960, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Chisapani–Nagarkot Trek', 'slug' => 'chisapani-nagarkot', 'type' => 'trek', 'region' => 'Kathmandu Valley rim', 'destination' => 'Kathmandu',
        'difficulty' => 'easy', 'season' => 'Year-round; clearest Himalayan views October–March.',
        'permits' => 'Shivapuri Nagarjun National Park entry permit.',
        'access' => 'Short drive from Kathmandu to Sundarijal; return from Nagarkot by road (about 1.5 hours).',
        'description' => 'A two-day walk along the northern and eastern rim of the Kathmandu Valley with Langtang and Ganesh Himal views.',
        'stops' => [
            'Sundarijal' => [27.7697, 85.4256, []], 'Chisapani' => [27.8167, 85.4469, ['Chisopani']], 'Nagarkot' => [27.7153, 85.5208, []],
        ],
        'stages' => [
            [1, 'Sundarijal', 'Chisapani', 300, 2215, null, 'walk', 'Through Shivapuri National Park past the Sundarijal reservoir.'],
            [2, 'Chisapani', 'Nagarkot', 420, 2175, null, 'walk', 'Via Jhule and Chauki Bhanjyang.'],
        ],
    ],

    // Day hikes: every leg is on day 1 and returns to a road head.
    [
        'name' => 'Shivapuri Peak Hike', 'slug' => 'shivapuri-peak-hike', 'type' => 'hike', 'region' => 'Kathmandu Valley', 'destination' => 'Kathmandu',
        'difficulty' => 'moderate', 'season' => 'Year-round; mornings are clearest.', 'permits' => 'Shivapuri Nagarjun National Park entry fee.',
        'access' => 'Taxi to Budhanilkantha, about 40 minutes from central Kathmandu.',
        'description' => 'A forest climb from the sleeping Vishnu at Budhanilkantha to the highest point on the valley rim.',
        // Nagi Gompa route reference: https://www.visitbudhanilkantha.com/activities/hiking/highlight/baghwar-hiking
        'stops' => ['Budhanilkantha' => [27.7650, 85.3650, ['Budhanilkantha Temple']], 'Shivapuri Peak' => [27.8167, 85.3833, ['Shivapuri', 'Shivapuri Danda']], 'Nagi Gompa' => [27.7832986, 85.3816777, ['Nagi Gumba']]],
        'via' => ['Budhanilkantha|Shivapuri Peak' => ['Nagi Gompa'], 'Shivapuri Peak|Budhanilkantha' => ['Nagi Gompa']],
        'stages' => [
            [1, 'Budhanilkantha', 'Shivapuri Peak', 240, null, 2732, 'walk', 'Via Nagi Gompa nunnery.'],
            [1, 'Shivapuri Peak', 'Budhanilkantha', 180, null, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Nagarkot to Changu Narayan Hike', 'slug' => 'nagarkot-changu-narayan-hike', 'type' => 'hike', 'region' => 'Kathmandu Valley', 'destination' => 'Bhaktapur',
        'difficulty' => 'easy', 'season' => 'Year-round.', 'permits' => 'Entry ticket at Changu Narayan temple.',
        'access' => 'Start in Nagarkot after the sunrise; road back from Changu Narayan to Bhaktapur.',
        'description' => 'Downhill along ridges and terraced fields from the Nagarkot viewpoint to the UNESCO-listed Changu Narayan temple.',
        // Trail reference: https://www.outdoornagarkot.com/changu-narayan-trail-detail
        'stops' => ['Nagarkot' => [27.7153, 85.5208, []], 'Changu Narayan' => [27.7161, 85.4278, ['Changu Narayan Temple', 'Changunarayan']], 'Telkot' => [27.712389, 85.4746265, []]],
        'via' => ['Nagarkot|Changu Narayan' => ['Telkot']],
        'stages' => [[1, 'Nagarkot', 'Changu Narayan', 240, null, 2175, 'walk', 'Via Telkot.']],
    ],
    [
        'name' => 'Champadevi Hike', 'slug' => 'champadevi-hike', 'type' => 'hike', 'region' => 'Kathmandu Valley', 'destination' => 'Kathmandu',
        'difficulty' => 'moderate', 'season' => 'Year-round; clearest October–March.', 'permits' => null,
        'access' => 'About 1 hour by road from Kathmandu to Pharping.',
        'description' => 'A ridge walk above Pharping to the Champadevi shrine with views across the valley to the Himalaya.',
        // Hattiban approach reference: https://neptrek.com/trip/champadevi-hiking/
        'stops' => ['Pharping' => [27.6136, 85.2639, []], 'Champadevi' => [27.6331, 85.2453, ['Champa Devi', 'Champadevi Temple']], 'Hattiban Himalayan Height Resort' => [27.6280819, 85.276303, ['Hattiban Resort', 'Haatiban Resort']]],
        'via' => ['Pharping|Champadevi' => ['Hattiban Himalayan Height Resort'], 'Champadevi|Pharping' => ['Hattiban Himalayan Height Resort']],
        'stages' => [
            [1, 'Pharping', 'Champadevi', 180, null, 2278, 'walk', null],
            [1, 'Champadevi', 'Pharping', 150, null, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Australian Camp and Dhampus Hike', 'slug' => 'australian-camp-dhampus-hike', 'type' => 'hike', 'region' => 'Annapurna', 'destination' => 'Pokhara',
        'difficulty' => 'easy', 'season' => 'Best October–April.', 'permits' => 'Annapurna Conservation Area Permit (ACAP).',
        'access' => 'About 1 hour by road from Pokhara to Kande; return from Phedi.',
        'description' => 'A gentle hill walk to a meadow facing Annapurna South, Machhapuchhre and Annapurna II, then down through Dhampus.',
        'stops' => ['Kande' => [28.2740, 83.8590, []], 'Australian Camp' => [28.2808, 83.8636, []], 'Dhampus' => [28.2880, 83.8740, []], 'Phedi' => [28.2560, 83.8680, []]],
        'stages' => [
            [1, 'Kande', 'Australian Camp', 90, null, 2060, 'walk', null],
            [1, 'Australian Camp', 'Dhampus', 90, null, null, 'walk', null],
            [1, 'Dhampus', 'Phedi', 90, null, null, 'walk', 'Bus or taxi back to Pokhara.'],
        ],
    ],
    [
        'name' => 'World Peace Pagoda Hike', 'slug' => 'world-peace-pagoda-hike', 'type' => 'hike', 'region' => 'Pokhara', 'destination' => 'Pokhara',
        'difficulty' => 'easy', 'season' => 'Year-round.', 'permits' => null,
        'access' => 'Boat across Phewa Lake from Lakeside to the trailhead.',
        'description' => 'A short forest climb from the shore of Phewa Lake to the white stupa overlooking Pokhara and the Annapurnas.',
        'stops' => ['Phewa Lake' => [28.2096, 83.9580, ['Lakeside', 'Phewa Tal']], 'World Peace Pagoda' => [28.2010, 83.9447, ['Shanti Stupa', 'World Peace Pagoda (Shanti Stupa)']], 'Damside' => [28.1980, 83.9620, ['Dam Side']]],
        'stages' => [
            [1, 'Phewa Lake', 'World Peace Pagoda', 90, null, 1100, 'walk', 'Start after the boat crossing.'],
            [1, 'World Peace Pagoda', 'Damside', 60, null, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Sarangkot Sunrise Hike', 'slug' => 'sarangkot-hike', 'type' => 'hike', 'region' => 'Pokhara', 'destination' => 'Pokhara',
        'difficulty' => 'moderate', 'season' => 'Best October–April for clear mornings.', 'permits' => null,
        'access' => 'Start from Lakeside, Pokhara.',
        'description' => 'A climb from Phewa Lake to the Sarangkot ridge for sunrise over Dhaulagiri, Annapurna and Machhapuchhre.',
        'stops' => ['Phewa Lake' => [28.2096, 83.9580, ['Lakeside', 'Phewa Tal']], 'Sarangkot' => [28.2437, 83.9575, ['Sarangkot Viewpoint']]],
        'stages' => [
            [1, 'Phewa Lake', 'Sarangkot', 150, null, 1600, 'walk', null],
            [1, 'Sarangkot', 'Phewa Lake', 120, null, null, 'walk', null],
        ],
    ],
    [
        'name' => 'Bandipur and Siddha Cave Hike', 'slug' => 'bandipur-siddha-cave-hike', 'type' => 'hike', 'region' => 'Tanahun', 'destination' => 'Bandipur',
        'difficulty' => 'easy', 'season' => 'Year-round.', 'permits' => 'Entry ticket and guide at Siddha Cave.',
        'access' => 'Start in Bandipur bazaar.',
        'description' => 'Downhill from the Newar hill town of Bandipur to one of Nepal\'s largest caves, and back up.',
        'stops' => ['Bandipur' => [27.9378, 84.4069, ['Bandipur Bazaar']], 'Siddha Cave' => [27.9320, 84.4190, ['Siddha Gufa', 'Siddha Gupha']]],
        'stages' => [
            [1, 'Bandipur', 'Siddha Cave', 90, null, null, 'walk', null],
            [1, 'Siddha Cave', 'Bandipur', 120, null, 1030, 'walk', null],
        ],
    ],
];
