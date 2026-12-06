
<?php

$path = __DIR__ . '/storage/app/nepal-places.geojsonseq';

if (!is_file($path)) {
    exit("Dataset not found: {$path}\n");
}

$handle = fopen($path, 'rb');

if (!$handle) {
    exit("Could not open dataset.\n");
}

$tagKeys = [
    'tourism',
    'historic',
    'natural',
    'leisure',
    'amenity',
    'place',
    'shop',
    'public_transport',
    'highway',
    'route',
    'man_made',
    'waterway',
    'landuse',
    'sport',
    'building',
    'aeroway',
    'railway',
    'boundary',
    'office',
];

$counts = [];
$geometryCounts = [];
$osmTypeCounts = [];

foreach ($tagKeys as $key) {
    $counts[$key] = [];
}

$total = 0;
$invalid = 0;
$lastProgress = 0;

while (($line = fgets($handle)) !== false) {
    $line = ltrim($line, "\x1E \t\n\r");

    if ($line === '') {
        continue;
    }

    $feature = json_decode($line, true);

    if (!is_array($feature)) {
        $invalid++;
        continue;
    }

    $total++;

    $geometry = $feature['geometry']['type'] ?? 'unknown';
    $properties = $feature['properties'] ?? [];

    $geometryCounts[$geometry] =
        ($geometryCounts[$geometry] ?? 0) + 1;

    $osmType = $properties['@type'] ?? 'unknown';

    $osmTypeCounts[$osmType] =
        ($osmTypeCounts[$osmType] ?? 0) + 1;

    foreach ($tagKeys as $key) {
        if (!isset($properties[$key])) {
            continue;
        }

        $value = (string) $properties[$key];

        $counts[$key][$value] =
            ($counts[$key][$value] ?? 0) + 1;
    }

    $position = ftell($handle);
    $progress = (int) (($position / filesize($path)) * 100);

    if ($progress >= $lastProgress + 5) {
        echo "Progress: {$progress}% | Records: {$total}\n";
        $lastProgress = $progress;
    }
}

fclose($handle);

echo "\n========== DATASET SUMMARY ==========\n";
echo "Total valid records: {$total}\n";
echo "Invalid records: {$invalid}\n";

echo "\n========== GEOMETRY TYPES ==========\n";
arsort($geometryCounts);
print_r($geometryCounts);

echo "\n========== OSM ELEMENT TYPES ==========\n";
arsort($osmTypeCounts);
print_r($osmTypeCounts);

echo "\n========== TAG DISTRIBUTION ==========\n";

foreach ($counts as $key => $values) {
    if (!$values) {
        continue;
    }

    arsort($values);

    echo "\n--- {$key} ---\n";

    foreach (array_slice($values, 0, 30, true) as $value => $count) {
        echo "{$value}: {$count}\n";
    }
}

echo "\nInspection completed.\n";
