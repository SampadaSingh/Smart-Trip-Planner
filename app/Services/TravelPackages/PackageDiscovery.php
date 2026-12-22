<?php

namespace App\Services\TravelPackages;

/**
 * Reads every permitted listing page and returns each package once, keyed by its canonical URL, with all
 * the categories it was listed under. A trek or expedition keeps its type when it also appears in the
 * cultural listing; a tour that appears there is a cultural tour.
 */
final class PackageDiscovery
{
    public function __construct(private SourceClient $client) {}

    /**
     * @return array{packages: array<string, array>, categories: array<string, array>, blocked: list<array>, listings: list<string>, duplicates: int}
     *
     * @throws SourceRefused when a permitted listing cannot be read, because a partial list would misclassify packages
     */
    public function discover(): array
    {
        $packages = [];
        $categories = [];
        $blocked = [];
        $listings = [];
        $duplicates = 0;
        foreach ((array) config('travel_packages.listings') as $category => $paths) {
            $found = [];
            $declared = null;
            foreach ($paths as $index => $path) {
                $url = $this->client->absolute($path);
                $total = null;
                for ($page = 1; $url !== null && $page <= (int) config('travel_packages.max_listing_pages'); $page++) {
                    if (in_array($category.' '.$url, $listings, true)) {
                        break;
                    }
                    if (! $this->client->allows($url)) {
                        $blocked[] = ['category' => $category, 'url' => $url, 'reason' => 'Disallowed by robots.txt; not requested.'];
                        break;
                    }
                    $listing = $this->parse($this->client->html($url), $url);
                    $listings[] = $category.' '.$url;
                    $total ??= $listing['declared'];
                    foreach ($listing['items'] as $item) {
                        if (isset($found[$item['url']]) || isset($packages[$item['url']])) {
                            $duplicates++;
                        }
                        $found[$item['url']] ??= $item['name'];
                    }
                    $url = $listing['next'];
                }
                $declared = $index === 0 ? $total : $declared;
            }
            foreach ($found as $url => $name) {
                $packages[$url] ??= ['url' => $url, 'name' => $name, 'external_id' => trim((string) parse_url($url, PHP_URL_PATH), '/'), 'categories' => []];
                $packages[$url]['categories'][] = $category;
            }
            $categories[$category] = ['declared' => $declared, 'discovered' => count($found)];
        }
        foreach ($packages as $url => $package) {
            $base = config('travel_packages.detail_types')[strtok($package['external_id'], '/')];
            $packages[$url]['type'] = $base === 'tour' && in_array('cultural-tours', $package['categories'], true) ? 'cultural_tour' : $base;
        }

        return ['packages' => $packages, 'categories' => $categories, 'blocked' => $blocked, 'listings' => $listings, 'duplicates' => $duplicates];
    }

    /** @return array{items: list<array{url: string, name: ?string}>, next: ?string, declared: ?int} */
    public function parse(string $html, string $pageUrl): array
    {
        $page = new SourcePage($html);
        $items = [];
        foreach ($page->node('ItemList')['itemListElement'] ?? [] as $entry) {
            $items[] = ['url' => $entry['url'] ?? $entry['item']['url'] ?? null, 'name' => $entry['name'] ?? $entry['item']['name'] ?? null];
        }
        // Pages without an ItemList (the cultural tours page) are read from their result cards.
        if ($items === []) {
            foreach ($page->all('//main//article['.SourcePage::hasClass('card').' or '.SourcePage::hasClass('row-card').']//h3//a[@href]') as $link) {
                $items[] = ['url' => $link->getAttribute('href'), 'name' => $page->text($link)];
            }
        }
        $clean = [];
        foreach ($items as $item) {
            if (($url = $this->canonical($item['url'])) !== null) {
                $clean[$url] ??= ['url' => $url, 'name' => SourcePage::clean($item['name'])];
            }
        }
        $next = $page->first('//link[@rel="next"][@href]')?->getAttribute('href')
            ?: $page->first('//main//a[@rel="next"][@href]')?->getAttribute('href');
        $next = $next ? html_entity_decode($next) : null;
        $main = $page->first('//main');
        $declared = $main !== null && preg_match('/\b(\d+) trips\b/', $main->textContent, $match) ? (int) $match[1] : null;

        return ['items' => array_values($clean), 'next' => $next !== null && $next !== $pageUrl && $this->client->isSource($next) ? $next : null, 'declared' => $declared];
    }

    /** One form per detail page (no query, fragment or trailing slash); null for anything else. */
    public function canonical(?string $url): ?string
    {
        $url = trim((string) $url);
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = $this->client->absolute($url);
        }
        if (! $this->client->isSource($url)) {
            return null;
        }
        $path = strtolower(rtrim((string) parse_url($url, PHP_URL_PATH), '/'));
        $types = implode('|', array_keys((array) config('travel_packages.detail_types')));

        return preg_match('#^/(?:'.$types.')/[a-z0-9][a-z0-9-]*$#', $path) ? $this->client->absolute($path) : null;
    }
}
