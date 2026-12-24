<?php

namespace App\Services\TravelPackages;

use DOMElement;

/**
 * Reads one package page into plain data. The schema.org TouristTrip block comes first; the "at a glance"
 * list, day items and photo captions fill in what it does not carry. Nothing is inferred: a value the page
 * does not state is null, published ranges ("4-5 hrs") are kept as text only, and long texts are cut to a
 * short excerpt because the source text is copyrighted.
 */
final class TravelPackageParser
{
    private const DESCRIPTION_LIMIT = 600;

    private const DAY_LIMIT = 320;

    /** @return array<string, mixed> */
    public function parse(string $html, string $url): array
    {
        $page = new SourcePage($html);
        $trip = $page->node('TouristTrip') ?? $page->node('Trip');
        $facts = $this->facts($page);
        [$days, $images, $warnings] = $this->days($page, $url);
        if ($trip === null) {
            $warnings[] = 'No schema.org TouristTrip data; name, description and price come from the page body only.';
        }
        $announced = $trip['itinerary']['numberOfItems'] ?? null;
        if (is_numeric($announced) && (int) $announced !== count($days)) {
            $warnings[] = 'The source describes '.(int) $announced.' days in '.count($days).' itinerary entries, so one entry can cover several days.';
        }

        $offer = $this->firstOf($trip['offers'] ?? null);
        $price = is_numeric($offer['price'] ?? null) && (float) $offer['price'] > 0 ? round((float) $offer['price'], 2) : null;
        $currency = is_string($offer['priceCurrency'] ?? null) && preg_match('/^[A-Z]{3}$/', $offer['priceCurrency']) ? $offer['priceCurrency'] : null;
        $validUntil = is_string($offer['validThrough'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}/', $offer['validThrough'], $match) ? $match[0] : null;
        $region = SourcePage::clean($this->firstOf($trip['touristDestination'] ?? null)['name'] ?? null);
        $altitude = $this->metres($facts['max altitude'] ?? null);
        [$start, $end] = $this->ends($facts['starts / ends'] ?? null);
        $modified = $page->node('WebPage')['dateModified'] ?? null;
        $canonical = $page->first('//link[@rel="canonical"][@href]')?->getAttribute('href') ?: ($trip['url'] ?? $url);

        return [
            'canonical_url' => $canonical,
            'name' => SourcePage::clean($trip['name'] ?? null) ?? $page->text($page->first('//h1')),
            'source_label' => SourcePage::clean($this->firstOf($trip['touristType'] ?? null)),
            'description' => $this->excerpt(SourcePage::clean($trip['description'] ?? null), self::DESCRIPTION_LIMIT),
            'region' => $region,
            'trip_code' => $facts['trip code'] ?? null,
            'duration_days' => preg_match('/(\d+)\s*days?\b/i', $facts['duration'] ?? '', $match) ? (int) $match[1] : null,
            'duration_nights' => preg_match('/(\d+)\s*nights?\b/i', $facts['duration'] ?? '', $match) ? (int) $match[1] : null,
            'start_name' => $start, 'end_name' => $end,
            'difficulty_label' => $facts['difficulty'] ?? null,
            'difficulty' => $this->difficulty($facts['difficulty'] ?? null),
            'max_altitude_m' => $altitude,
            'price' => $price, 'currency' => $price === null ? null : $currency,
            'price_basis' => $price === null ? null : $page->text($page->first('//main//*['.SourcePage::hasClass('factbar__per').']')),
            'price_valid_until' => $price === null ? null : $validUntil,
            'best_season' => $facts['best season'] ?? null,
            'accommodation' => $facts['accommodation'] ?? null, 'meals' => $facts['meals'] ?? null, 'transport' => $facts['transport'] ?? null,
            'permits' => $facts['permits'] ?? null, 'group_size' => $facts['group size'] ?? null,
            'inclusions' => $this->listItems($page, 'incbox--yes'), 'exclusions' => $this->listItems($page, 'incbox--no'),
            'modified_at' => is_string($modified) && strtotime($modified) !== false ? $modified : null,
            'days' => $days,
            'images' => $this->images($page, $images, $trip['image'] ?? null),
            'warnings' => $warnings,
        ];
    }

    /** The "at a glance" list, keyed by lower-case label. */
    private function facts(SourcePage $page): array
    {
        $facts = [];
        foreach ($page->all('//dl['.SourcePage::hasClass('facts').']/div') as $row) {
            $label = $page->text($page->first('.//dt', $row));
            if ($label !== null) {
                $facts[mb_strtolower($label)] ??= $page->text($page->first('.//dd', $row));
            }
        }

        return $facts;
    }

    /**
     * Day items in page order. A day's facts are published in a fixed order (place, altitude, distance,
     * time, activity, meals, lodging); units identify the numbers and "Meals:" separates activity from
     * lodging, so an unlabelled fact is placed by its position and never guessed from its wording.
     */
    private function days(SourcePage $page, string $url): array
    {
        $days = [];
        $images = [];
        $warnings = [];
        foreach ($page->all('//details['.SourcePage::hasClass('day').']') as $index => $item) {
            $number = $page->text($page->first('.//*['.SourcePage::hasClass('day__no-num').']', $item));
            if (! preg_match('/^\d+/', (string) $number, $match)) {
                $warnings[] = 'Itinerary item '.($index + 1).' has no day number and was not stored.';

                continue;
            }
            $day = ['day' => (int) $match[0], 'title' => $page->text($page->first('.//h3', $item)), 'route_text' => null, 'from' => null, 'to' => null,
                'altitude_m' => null, 'distance_km' => null, 'distance_text' => null, 'duration_minutes' => null, 'duration_text' => null,
                'activity' => null, 'meals' => null, 'accommodation' => null];
            $facts = array_values(array_filter(array_map(fn ($fact) => $page->text($fact), $page->all('.//*['.SourcePage::hasClass('day__fact').']', $item))));
            $afterMeals = false;
            foreach ($facts as $position => $fact) {
                if (preg_match('/→|->/u', $fact)) {
                    $stops = array_values(array_filter(array_map('trim', preg_split('/→|->/u', $fact))));
                    $day['route_text'] = $fact;
                    $day['from'] = $stops[0] ?? null;
                    $day['to'] = $stops === [] ? null : end($stops);
                } elseif (preg_match('/^[\d.,]+\s*m$/u', $fact)) {
                    $day['altitude_m'] = $this->metres($fact);
                } elseif (preg_match('/^[\d.,]+(\s*[-–]\s*[\d.,]+)?\s*km$/iu', $fact, $match)) {
                    $day['distance_text'] = $fact;
                    $day['distance_km'] = isset($match[1]) ? null : round((float) str_replace(',', '', $fact), 2);
                } elseif (preg_match('/^([\d.]+)(\s*[-–]\s*[\d.]+)?\s*(hrs?|hours?|mins?|minutes?)$/iu', $fact, $match)) {
                    $day['duration_text'] = $fact;
                    $day['duration_minutes'] = $match[2] !== '' ? null : (int) round((float) $match[1] * (stripos($match[3], 'h') === 0 ? 60 : 1));
                } elseif (preg_match('/^meals\s*:\s*(.*)$/iu', $fact, $match)) {
                    $day['meals'] = $match[1] !== '' ? $match[1] : null;
                    $afterMeals = true;
                } elseif (preg_match('/\d.*\b(hrs?|hours?|mins?|km)$/iu', $fact)) {
                    // A number with a unit that does not read as a time or distance is a source error.
                    $warnings[] = 'Day '.$day['day'].': the value "'.mb_substr($fact, 0, 80).'" is not readable and was left out.';
                } elseif ($position === 0) {
                    $day['route_text'] = $day['from'] = $day['to'] = $fact;
                } elseif (! $afterMeals && $day['activity'] === null) {
                    $day['activity'] = $fact;
                } elseif ($day['accommodation'] === null) {
                    // Lodging is published last, also on days that list no meals.
                    $day['accommodation'] = $fact;
                } else {
                    $warnings[] = 'Day '.$day['day'].': "'.mb_substr($fact, 0, 80).'" was not recognised.';
                }
            }
            $day['description'] = $this->excerpt($page->text($page->first('.//*['.SourcePage::hasClass('prose').']//p', $item)), self::DAY_LIMIT);
            $day['source_url'] = $url.($item->getAttribute('id') !== '' ? '#'.$item->getAttribute('id') : '');
            $days[] = $day;
            foreach ($page->all('.//a[@data-gallery-item][@href]', $item) as $link) {
                $images[] = [$link, $day['day']];
            }
        }
        $numbers = array_column($days, 'day');
        $sorted = $numbers;
        sort($sorted);
        if ($numbers !== $sorted || count(array_unique($numbers)) !== count($numbers)) {
            $warnings[] = 'Day numbers are repeated or out of order on the source page; the page order was kept.';
        }

        return [$days, $images, $warnings];
    }

    /**
     * Gallery photos first, then day photos, each URL once. Captions, alt text and credits are the
     * published ones; the gallery's descriptive alt text wins over a repeated caption.
     */
    private function images(SourcePage $page, array $dayImages, mixed $main): array
    {
        $found = [];
        $rejected = 0;
        $links = array_map(fn ($link) => [$link, null], $page->all('//main//a[@data-gallery-item][@href][not(ancestor::details)]'));
        foreach ([...$links, ...$dayImages] as [$link, $day]) {
            $url = ImageReference::validUrl($link->getAttribute('href'));
            if ($url === null) {
                $rejected++;

                continue;
            }
            $img = $page->first('.//img', $link);
            $caption = SourcePage::clean($link->getAttribute('data-caption'));
            $alt = SourcePage::clean($img?->getAttribute('alt') ?? '');
            if (! isset($found[$url])) {
                $found[$url] = ['url' => $url, 'thumbnail_url' => $this->thumbnail($img), 'caption' => $caption, 'alt_text' => $alt, 'day' => $day]
                    + ImageReference::credit(SourcePage::clean($link->getAttribute('data-credit')));

                continue;
            }
            $found[$url]['day'] ??= $day;
            $found[$url]['caption'] ??= $caption;
            if ($alt !== null && ($found[$url]['alt_text'] === null || $found[$url]['alt_text'] === $found[$url]['caption'])) {
                $found[$url]['alt_text'] = $alt;
            }
        }
        // A page without a gallery may still name its photo in the structured data, with no credit.
        $url = ImageReference::validUrl(is_string($this->firstOf($main)) ? $this->firstOf($main) : null);
        if ($found === [] && $url !== null) {
            $found[$url] = ['url' => $url, 'thumbnail_url' => null, 'caption' => null, 'alt_text' => null, 'day' => null] + ImageReference::credit(null);
        }

        return ['items' => array_values($found), 'rejected' => $rejected];
    }

    /** A medium rendition offered by the page itself; tiny ones are skipped. */
    private function thumbnail(?DOMElement $img): ?string
    {
        foreach (preg_split('/\s*,\s*/', $img?->getAttribute('srcset') ?? '') as $candidate) {
            [$url, $width] = array_pad(preg_split('/\s+/', trim($candidate)), 2, '');
            if ((int) $width >= 700 && (int) $width <= 1000 && ImageReference::validUrl($url) !== null) {
                return $url;
            }
        }

        return ImageReference::validUrl($img?->getAttribute('src'));
    }

    private function listItems(SourcePage $page, string $box): array
    {
        $items = array_map(fn ($item) => $page->text($item), $page->all('//main//*['.SourcePage::hasClass($box).']//li'));

        return array_values(array_unique(array_map(fn ($text) => mb_substr($text, 0, 300), array_filter($items))));
    }

    private function ends(?string $value): array
    {
        $parts = $value === null ? [] : array_values(array_filter(array_map('trim', preg_split('/→|->/u', $value))));

        return $parts === [] ? [null, null] : [$parts[0], end($parts)];
    }

    /** The site's own scale is Easy, Moderate, Challenging, Strenuous, Technical; the label is kept as well. */
    private function difficulty(?string $label): ?string
    {
        $label = mb_strtolower((string) $label);

        return match (true) {
            str_contains($label, 'easy') => 'easy',
            str_contains($label, 'moderate') => 'moderate',
            (bool) preg_match('/challenging|strenuous|technical|hard|difficult/', $label) => 'hard',
            default => null,
        };
    }

    private function metres(?string $value): ?int
    {
        if ($value === null || ! preg_match('/(\d[\d,]*)(?:\.\d+)?\s*m\b/u', $value, $match)) {
            return null;
        }
        $metres = (int) str_replace(',', '', $match[1]);

        return $metres > 0 && $metres <= 9000 ? $metres : null;
    }

    private function firstOf(mixed $value): mixed
    {
        return is_array($value) && array_is_list($value) ? ($value[0] ?? null) : $value;
    }

    /** Whole sentences up to the limit, or a word-boundary cut when the first sentence is longer. */
    private function excerpt(?string $text, int $limit): ?string
    {
        if ($text === null || mb_strlen($text) <= $limit) {
            return $text;
        }
        $excerpt = '';
        foreach (preg_split('/(?<=[.!?])\s+/u', $text) as $sentence) {
            if (mb_strlen($excerpt.' '.$sentence) > $limit) {
                break;
            }
            $excerpt = trim($excerpt.' '.$sentence);
        }

        return $excerpt !== '' ? $excerpt : rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, $limit), ' ') ?: $limit), ' ,;').'…';
    }
}
