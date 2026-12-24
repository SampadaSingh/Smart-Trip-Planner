<?php

/*
 * Source for `php artisan catalog:import-nepal-himalayan-hiker`.
 *
 * Checked 2026-12-22: robots.txt allows every listing and detail page below with a one-second crawl
 * delay (it disallows booking, search, print, PDF and departure pages, which are never requested), and
 * the booking terms contain no clause against automated reading. The site is "All rights reserved", so
 * only facts and short attributed excerpts are stored, and photos stay on the source site.
 * robots.txt is read again on every run and always wins over this file.
 */
return [
    'source' => [
        'key' => 'nepalhimalayanhiker',
        'name' => 'Nepal Himalayan Hiker',
        'base_url' => 'https://www.nepalhimalayanhiker.com',
        'user_agent' => 'SmartTripPlanner-ReferenceImporter/1.0 (travel package reference import; respects robots.txt)',
        'delay_ms' => 1250, // never faster than the robots.txt Crawl-delay
        'timeout' => 25,
        'max_page_bytes' => 5 * 1024 * 1024,
    ],

    /*
     * Listing pages per category, followed through rel="next". The cultural tours page shows only part of
     * its list, so its two "filter these trips" listings are read as well.
     */
    'listings' => [
        'treks' => ['/treks'],
        'expeditions' => ['/expeditions'],
        'tours' => ['/tours'],
        'cultural-tours' => ['/activities/cultural-tours', '/treks?activity=cultural-tours', '/tours?activity=cultural-tours'],
    ],
    'max_listing_pages' => 40,

    // The first path segment of a detail page decides its base type.
    'detail_types' => ['treks' => 'trek', 'expeditions' => 'expedition', 'tours' => 'tour'],

    // Remote photo references are accepted only from these hosts and this path.
    'image_hosts' => ['www.nepalhimalayanhiker.com'],
    'image_path_prefix' => '/upload/',

    // Stop after this many refused or failed detail pages in a row.
    'max_consecutive_failures' => 5,

    // Under storage/app/private, which is not committed.
    'report_directory' => 'travel-package-imports',
];
