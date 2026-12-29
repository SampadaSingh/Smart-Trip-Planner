<?php

/*
 * Opening hours that have a source. Attractions not listed here are unknown; hours are never guessed
 * from the type of place. Days are 0 (Sunday) to 6 (Saturday). "confirmed" means the venue's own page
 * was read; the others are shown to travellers with "check before you go". Null times mean open 24
 * hours. Checked 2026-12-29.
 */
return [
    1 => ['name' => 'Garden of Dreams', 'opens' => '09:00', 'closes' => '21:00', 'confirmed' => true,
        'basis' => 'Regular visitor hours published by the Garden of Dreams Development Committee: https://gardenofdreams.org.np/contact/'],
    2 => ['name' => 'Phewa Lake', 'opens' => null, 'closes' => null, 'confirmed' => false,
        'basis' => 'NepalVerifiedCatalogSeeder, citing https://tourism.pokharamun.gov.np/destinations/1; the cited page did not load.'],
    4 => ['name' => 'Begnas Lake', 'opens' => null, 'closes' => null, 'confirmed' => false,
        'basis' => 'NepalVerifiedCatalogSeeder, citing https://tourism.pokharamun.gov.np/destinations/5; the cited page did not load.'],
    17 => ['name' => 'Tansen Durbar', 'opens' => '09:00', 'closes' => '17:00', 'confirmed' => false,
        'basis' => 'Travel listings (trip.com and others); not confirmed by the museum.'],
    23 => ['name' => 'Davis Falls', 'opens' => '06:00', 'closes' => '18:00', 'confirmed' => false,
        'basis' => 'Earlier catalog record citing Pokhara Tourism, matched by travel listings; the cited page did not load.'],
    24 => ['name' => 'Narayanhiti Palace', 'opens' => '09:30', 'closes' => '14:30', 'closed' => [2, 3], 'confirmed' => true,
        'basis' => 'Museum information page, also closed on public holidays: https://www.narayanhitipalacemuseum.com/about/museum-information/'],
    40 => ['name' => 'Basantapur Durbar Square', 'opens' => null, 'closes' => null, 'confirmed' => false,
        'basis' => 'NepalVerifiedCatalogSeeder, citing https://kathmandu.gov.np/en/heritages; the cited page did not load.'],
    44 => ['name' => 'Natural History Museum of Nepal', 'opens' => '10:00', 'closes' => '16:00', 'closed' => [6], 'confirmed' => false,
        'basis' => 'Museum website as quoted by web search (the page did not load): winter 10:00-16:00, summer to 17:00, closed Saturdays and public holidays. https://nhmnepal.edu.np/plan-your-visit/'],
    50 => ['name' => 'Patan Museum', 'opens' => '10:30', 'closes' => '17:30', 'confirmed' => false,
        'basis' => 'The window shared by the earlier catalog record (08:00-17:30) and travel listings (10:30-17:30).'],
    53 => ['name' => 'Gupteshwor Mahadev Cave', 'opens' => '07:00', 'closes' => '18:00', 'confirmed' => true,
        'basis' => 'Opening time published on the cave website: https://gupteshworcave.com.np/'],
    54 => ['name' => 'Bat Cave', 'opens' => '06:00', 'closes' => '18:00', 'confirmed' => false,
        'basis' => 'OpenStreetMap opening_hours tag.'],
    58 => ['name' => 'Boudhanath', 'opens' => null, 'closes' => null, 'confirmed' => false,
        'basis' => 'NepalVerifiedCatalogSeeder, citing https://kathmandu.gov.np/en/heritages; the cited page did not load.'],
    97 => ['name' => 'Shashwat Dham', 'opens' => '06:00', 'closes' => '18:00', 'confirmed' => false,
        'basis' => 'OpenStreetMap opening_hours tag.'],
    106 => ['name' => 'Swayambhunath', 'opens' => null, 'closes' => null, 'confirmed' => false,
        'basis' => 'NepalVerifiedCatalogSeeder, citing https://kathmandu.gov.np/en/heritages; the cited page did not load.'],
];
