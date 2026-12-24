<?php

namespace App\Services\TravelPackages;

use App\Services\Treks\RobotsPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * One polite, sequential reader of the configured site: robots.txt first, one identifying user agent,
 * a pause before every request, no redirects off the requested page and no retries. A refusal
 * (401, 403, 429 or a bot challenge) asks the caller to stop the whole run.
 */
final class SourceClient
{
    private ?RobotsPolicy $robots = null;

    private int $delayMs = 0;

    public int $requests = 0;

    public function robots(): RobotsPolicy
    {
        if ($this->robots !== null) {
            return $this->robots;
        }
        $source = config('travel_packages.source');
        try {
            $response = $this->request($this->absolute('/robots.txt'));
            // No robots file means no restrictions; any other error means the rules are unknown, so stop.
            $this->robots = match (true) {
                $response->successful() => RobotsPolicy::parse($response->body(), $source['user_agent']),
                in_array($response->status(), [404, 410], true) => RobotsPolicy::allowAll(),
                default => RobotsPolicy::denyAll(),
            };
        } catch (ConnectionException) {
            $this->robots = RobotsPolicy::denyAll();
        }
        $this->delayMs = max((int) $source['delay_ms'], (int) ceil(($this->robots->crawlDelay ?? 0) * 1000));

        return $this->robots;
    }

    public function delayMs(): int
    {
        return $this->delayMs;
    }

    public function allows(string $url): bool
    {
        $parts = parse_url($url);

        return $this->isSource($url)
            && $this->robots()->allows(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }

    public function isSource(string $url): bool
    {
        $base = parse_url((string) config('travel_packages.source.base_url'));
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? '') === $base['scheme'] && strtolower($parts['host'] ?? '') === $base['host']
            && ! isset($parts['user']) && ! isset($parts['port']);
    }

    public function absolute(string $path): string
    {
        return rtrim((string) config('travel_packages.source.base_url'), '/').'/'.ltrim($path, '/');
    }

    /** @throws SourceRefused */
    public function html(string $url): string
    {
        if (! $this->allows($url)) {
            throw new SourceRefused('Disallowed by robots.txt or outside the source site; not requested.', blocked: true);
        }
        Sleep::usleep($this->delayMs * 1000);
        try {
            $response = $this->request($url);
        } catch (ConnectionException $exception) {
            throw new SourceRefused('Connection failed: '.Str::limit($exception->getMessage(), 160));
        }
        if (in_array($response->status(), [401, 403, 429], true) || $response->header('cf-mitigated') === 'challenge') {
            throw new SourceRefused('The site refused the request (HTTP '.$response->status().').', blocked: true, stop: true);
        }
        if ($response->redirect()) {
            throw new SourceRefused('HTTP '.$response->status().' redirect to '.Str::limit($response->header('Location'), 200).'; not followed.');
        }
        if (! $response->successful()) {
            throw new SourceRefused('HTTP '.$response->status().'.');
        }
        if (! str_contains(strtolower($response->header('Content-Type')), 'html')) {
            throw new SourceRefused('The response is not an HTML page.');
        }
        if (strlen($response->body()) > (int) config('travel_packages.source.max_page_bytes')) {
            throw new SourceRefused('The page is larger than the allowed size.');
        }

        return $response->body();
    }

    private function request(string $url): Response
    {
        $source = config('travel_packages.source');
        $this->requests++;

        return Http::withUserAgent($source['user_agent'])->timeout((int) $source['timeout'])->accept('text/html,text/plain')
            ->withoutRedirecting()->get($url);
    }
}
