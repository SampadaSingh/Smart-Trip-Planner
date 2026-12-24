<?php

namespace App\Services\Treks;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Reads one trekking package page into plain reference data.
 *
 * Package facts come from the page's schema.org TouristTrip block and its "facts" list; the day-wise
 * route comes from the itinerary's day items. Nothing is inferred: a value the page does not state is
 * returned as null, and day descriptions are cut to a short summary with the source URL kept for
 * attribution.
 */
final class TrekReferenceParser
{
    private const DESCRIPTION_LIMIT = 320;

    private const ACCOMMODATION_WORDS = ['teahouse', 'tea house', 'lodge', 'hotel', 'camp', 'guesthouse', 'guest house', 'homestay', 'resort', 'tent'];

    private const ACTIVITY_WORDS = ['trek', 'hike', 'walk', 'flight', 'fly', 'drive', 'jeep', 'bus', 'transfer', 'rest', 'arrival', 'departure', 'sightseeing', 'acclimati'];

    /** @return array<string, mixed> */
    public function parse(string $html, string $url): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $trip = $this->touristTrip($xpath);
        $facts = $this->facts($xpath);
        $days = $this->days($xpath);
        $warnings = [];
        if ($trip === null) {
            $warnings[] = 'No schema.org TouristTrip data was found; name and price come from the page body only.';
        }
        if ($days === []) {
            $warnings[] = 'No day-by-day itinerary was found on the page.';
        }

        $canonical = $trip['url'] ?? $url;
        $name = $this->clean($trip['name'] ?? $this->text($xpath->query('//h1')->item(0)));
        $offer = $trip['offers'] ?? null;
        $offer = is_array($offer) && array_is_list($offer) ? ($offer[0] ?? null) : $offer;
        $price = is_array($offer) && is_numeric($offer['price'] ?? null) ? round((float) $offer['price'], 2) : null;
        $currency = is_array($offer) && is_string($offer['priceCurrency'] ?? null) && preg_match('/^[A-Z]{3}$/', $offer['priceCurrency'])
            ? $offer['priceCurrency'] : null;
        $validThrough = is_array($offer) && is_string($offer['validThrough'] ?? null) ? substr($offer['validThrough'], 0, 10) : null;
        $destination = $trip['touristDestination'] ?? null;
        $destination = is_array($destination) && array_is_list($destination) ? ($destination[0] ?? null) : $destination;
        $region = is_array($destination) ? $this->clean($destination['name'] ?? null) : null;

        $first = $days[0] ?? null;
        $last = $days === [] ? null : $days[count($days) - 1];
        $walking = array_filter($days, fn ($day) => $day['mode'] === 'walk' && $day['distance_km'] !== null);
        $altitudes = array_filter(array_column($days, 'altitude_m'));

        return [
            'external_id' => $this->slug($canonical),
            'source_url' => $canonical,
            'name' => $name,
            'description' => $this->summary($trip['description'] ?? null, 600),
            'region' => $region,
            'difficulty_label' => $facts['difficulty'] ?? null,
            'difficulty' => $this->difficulty($facts['difficulty'] ?? null),
            'duration_days' => $this->durationDays($facts['duration'] ?? null) ?? ($days === [] ? null : max(array_column($days, 'day'))),
            'max_altitude_m' => $this->altitude($facts['max altitude'] ?? null) ?? ($altitudes ? max($altitudes) : null),
            'price' => $price,
            'currency' => $price === null ? null : $currency,
            'price_basis' => $price === null ? null : trim('Published per-person price'.($validThrough ? ', offer valid through '.$validThrough : '')),
            'accommodation' => $facts['accommodation'] ?? null,
            'meals' => $facts['meals'] ?? null,
            'transport' => $facts['transport'] ?? null,
            'season' => $facts['best season'] ?? null,
            'start_name' => $first['from'] ?? null,
            'end_name' => $last['to'] ?? null,
            'total_distance_km' => $walking ? round(array_sum(array_column($walking, 'distance_km')), 1) : null,
            'inclusions' => $this->listItems($xpath, 'incbox--yes'),
            'exclusions' => $this->listItems($xpath, 'incbox--no'),
            'days' => $days,
            'warnings' => $warnings,
        ];
    }

    /** The TouristTrip node of the page's JSON-LD, if any. */
    private function touristTrip(DOMXPath $xpath): ?array
    {
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (! is_array($data)) {
                continue;
            }
            $nodes = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);
            foreach ($nodes as $node) {
                $types = (array) ($node['@type'] ?? []);
                if (in_array('TouristTrip', $types, true) || in_array('Trip', $types, true)) {
                    return $node;
                }
            }
        }

        return null;
    }

    /** Package facts keyed by lower-case label, without the tooltip text. */
    private function facts(DOMXPath $xpath): array
    {
        $facts = [];
        foreach ($xpath->query('//dl[contains(concat(" ", normalize-space(@class), " "), " facts ")]/div') as $row) {
            $label = $xpath->query('.//dt', $row)->item(0);
            $value = $xpath->query('.//dd', $row)->item(0);
            if ($label === null || $value === null) {
                continue;
            }
            $value = $value->cloneNode(true);
            foreach ((new DOMXPath($value->ownerDocument))->query('.//*[contains(@class, "fact-note")]', $value) as $note) {
                $note->parentNode?->removeChild($note);
            }
            $key = mb_strtolower($this->text($label));
            $facts[$key] = $this->text($value) ?: null;
        }

        return $facts;
    }

    /** @return list<array<string, mixed>> */
    private function days(DOMXPath $xpath): array
    {
        $days = [];
        foreach ($xpath->query('//details[contains(concat(" ", normalize-space(@class), " "), " day ")]') as $item) {
            $number = (int) $this->text($xpath->query('.//*[contains(@class, "day__no-num")]', $item)->item(0));
            if ($number < 1) {
                continue;
            }
            $title = $this->text($xpath->query('.//h3', $item)->item(0));
            $facts = [];
            foreach ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " day__fact ")]', $item) as $fact) {
                $facts[] = $this->text($fact);
            }
            $day = ['day' => $number, 'title' => $title ?: null, 'from' => null, 'to' => null, 'altitude_m' => null,
                'distance_km' => null, 'walking_minutes' => null, 'activity' => null, 'meals' => null, 'accommodation' => null];
            foreach ($facts as $index => $fact) {
                $lower = mb_strtolower($fact);
                if (str_contains($fact, '→') || str_contains($fact, '->')) {
                    [$from, $to] = array_map('trim', preg_split('/\s*(?:→|->)\s*/u', $fact, 2));
                    $day['from'] = $from ?: null;
                    $day['to'] = $to ?: null;
                } elseif (preg_match('/^([\d.,]+)\s*m$/u', $fact, $match)) {
                    $day['altitude_m'] = (int) str_replace([',', '.'], '', $match[1]);
                } elseif (preg_match('/^([\d.]+)(?:\s*[-–]\s*([\d.]+))?\s*km$/u', $fact, $match)) {
                    $day['distance_km'] = round(((float) $match[1] + (float) ($match[2] ?? $match[1])) / 2, 1);
                } elseif (($minutes = $this->minutes($lower)) !== null) {
                    $day['walking_minutes'] = $minutes;
                } elseif (str_starts_with($lower, 'meals')) {
                    $day['meals'] = trim(preg_replace('/^meals\s*:?\s*/i', '', $fact)) ?: null;
                } elseif ($index === 0) {
                    // The first fact is always the day's place: "A → B", or one name for a day spent there.
                    $day['from'] = $day['to'] = $fact;
                } elseif ($this->contains($lower, self::ACCOMMODATION_WORDS)) {
                    $day['accommodation'] = $fact;
                } elseif ($this->contains($lower, self::ACTIVITY_WORDS)) {
                    $day['activity'] = $fact;
                }
            }
            $body = $xpath->query('.//*[contains(@class, "prose")]//p', $item)->item(0);
            $day['description'] = $this->summary($body === null ? null : $this->text($body), self::DESCRIPTION_LIMIT);
            $day['mode'] = $this->mode($day['title'], $day['activity']);
            $days[] = $day;
        }
        usort($days, fn ($a, $b) => $a['day'] <=> $b['day']);

        return $days;
    }

    /** walk | jeep | flight | rest, matching TrekkingStage::MODES. */
    private function mode(?string $title, ?string $activity): string
    {
        $title = mb_strtolower((string) $title);
        $activity = mb_strtolower((string) $activity);
        if (preg_match('/^(rest|spare|acclimati)/', $title) || str_contains($activity, 'rest') || str_contains($activity, 'acclimati')) {
            return 'rest';
        }
        if ($this->contains($activity, ['trek', 'hike', 'walk'])) {
            return 'walk';
        }
        if ($this->contains($activity, ['flight', 'fly'])) {
            return 'flight';
        }
        if ($this->contains($activity, ['drive', 'jeep', 'bus', 'transfer'])) {
            return 'jeep';
        }

        return $this->contains($title, ['trek', 'walk', 'hike']) ? 'walk' : 'rest';
    }

    private function minutes(string $value): ?int
    {
        if (preg_match('/^([\d.]+)(?:\s*[-–]\s*([\d.]+))?\s*(?:hrs?|hours?)$/u', $value, $match)) {
            return (int) round(((float) $match[1] + (float) ($match[2] ?? $match[1])) / 2 * 60);
        }
        if (preg_match('/^([\d.]+)(?:\s*[-–]\s*([\d.]+))?\s*(?:mins?|minutes?)$/u', $value, $match)) {
            return (int) round(((float) $match[1] + (float) ($match[2] ?? $match[1])) / 2);
        }

        return null;
    }

    private function listItems(DOMXPath $xpath, string $box): array
    {
        $items = [];
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " '.$box.' ")]//li') as $item) {
            $text = $this->text($item);
            if ($text !== '') {
                $items[] = mb_substr($text, 0, 255);
            }
        }

        return array_values(array_unique($items));
    }

    private function difficulty(?string $label): string
    {
        $label = mb_strtolower((string) $label);

        return match (true) {
            $label === '' => 'unknown',
            $this->contains($label, ['easy', 'gentle', 'leisure']) => 'easy',
            $this->contains($label, ['moderate', 'medium']) => 'moderate',
            $this->contains($label, ['challenging', 'strenuous', 'difficult', 'hard', 'demanding', 'technical']) => 'hard',
            default => 'unknown',
        };
    }

    private function durationDays(?string $value): ?int
    {
        return $value !== null && preg_match('/(\d+)\s*days?/i', $value, $match) ? (int) $match[1] : null;
    }

    private function altitude(?string $value): ?int
    {
        return $value !== null && preg_match('/([\d.,]+)\s*m\b/u', $value, $match) ? (int) str_replace([',', '.'], '', $match[1]) : null;
    }

    private function slug(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return mb_substr(basename($path) ?: sha1($url), 0, 150);
    }

    /** First sentences up to the limit, never a mid-word cut. */
    private function summary(?string $text, int $limit): ?string
    {
        $text = $this->clean($text);
        if ($text === null || mb_strlen($text) <= $limit) {
            return $text;
        }
        $sentences = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];
        $summary = '';
        foreach ($sentences as $sentence) {
            if (mb_strlen($summary.' '.$sentence) > $limit) {
                break;
            }
            $summary = trim($summary.' '.$sentence);
        }

        return $summary !== '' ? $summary : rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, $limit), ' ') ?: $limit), ' ,;').'…';
    }

    private function contains(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function text(?DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }
        if ($node instanceof DOMElement) {
            $node = $node->cloneNode(true);
            foreach ((new DOMXPath($node->ownerDocument))->query('.//*[contains(@class, "sr-only")]', $node) as $hidden) {
                $hidden->parentNode?->removeChild($hidden);
            }
        }

        return $this->clean($node->textContent) ?? '';
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $value === '' ? null : $value;
    }
}
