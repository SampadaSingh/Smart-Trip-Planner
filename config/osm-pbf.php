<?php

return [
    'directory' => storage_path('app/private/osm-pbf'),
    'python' => env('OSM_PBF_PYTHON', storage_path('app/private/osm-venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'curl' => env('OSM_PBF_CURL', PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl'),
    'max_bytes' => 2 * 1024 * 1024 * 1024,
    'assignment_radius_meters' => 25000,
    // Only deployment-controlled sources may be downloaded.
    'regions' => [
        'NP' => ['url' => 'https://download.geofabrik.de/asia/nepal-latest.osm.pbf', 'bounds' => [26.0, 80.0, 31.0, 89.0]],
    ],
];
