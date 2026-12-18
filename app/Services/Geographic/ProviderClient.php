<?php

namespace App\Services\Geographic;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Psr\Http\Message\ResponseInterface;
use Throwable;

class ProviderClient
{
    public function request(string $provider, string $path, array $parameters, Closure $normalize, string $method = 'GET', bool $expectsList = false): array
    {
        $settings = config("geographic.providers.{$provider}");
        if (! is_array($settings) || ! filter_var($settings['url'] ?? null, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($settings['url'], PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new GeographicException('Configure a valid geographic provider endpoint before using this service.');
        }
        $url = rtrim($settings['url'], '/').$path;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $contact = trim((string) config('geographic.contact'));
        $key = 'geographic:response:'.hash('sha256', json_encode([$url, $method, $parameters, $expectsList]));
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $requestLock = Cache::lock($key.':lock', ((int) config('geographic.timeout', 20) + 15) * 4);
        if (! $requestLock->get()) {
            throw new GeographicException('This geographic request is already being processed. Please try again.', 429, 2);
        }
        try {
            if (is_array($cached = Cache::get($key))) {
                return $cached;
            }
            $result = $this->fetch($provider, $url, $parameters, $normalize, $method, $contact, $expectsList);
            Cache::put($key, $result, max(1, (int) ($settings['ttl'] ?? 3600)));

            return $result;
        } finally {
            $requestLock->release();
        }
    }

    private function fetch(string $provider, string $url, array $parameters, Closure $normalize, string $method, string $contact, bool $expectsList): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $budget = 'geographic:budget:'.hash('sha256', $host);
        $interval = max($host === 'nominatim.openstreetmap.org' ? 1 : 0.01, (float) config("geographic.providers.{$provider}.interval", 1));
        $attempts = min(3, max(0, (int) config('geographic.retries', 1))) + 1;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $lock = Cache::lock($budget.':lock', (int) config('geographic.timeout', 20) + 15);
            if (! $lock->get()) {
                throw new GeographicException('The geographic service is busy. Please try again shortly.', 429, 1);
            }
            $retry = false;
            try {
                $now = (float) now()->format('U.u');
                $next = (float) Cache::get($budget.':next', 0);
                if ($next > $now) {
                    throw new GeographicException('The geographic service request limit has been reached. Please try again shortly.', 429, max(1, (int) ceil($next - $now)));
                }
                Cache::put($budget.':next', $now + $interval, 3600);
                $maxBytes = (int) config('geographic.max_response_bytes', 8388608);
                $http = Http::acceptJson()->withHeaders(['Accept-Encoding' => 'identity'])
                    ->withUserAgent(trim(config('geographic.user_agent').' (+'.config('app.url').') '.$contact))
                    ->connectTimeout(max(1, (int) config('geographic.connect_timeout', 5)))
                    ->timeout(max(1, (int) config('geographic.timeout', 20)))
                    ->withoutRedirecting()->withOptions([
                        'decode_content' => false,
                        'on_headers' => static function (ResponseInterface $response) use ($maxBytes): void {
                            if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                                throw new GeographicException('The geographic response was too large. Please narrow your search.');
                            }
                        },
                        'progress' => static function ($total, $downloaded) use ($maxBytes): void {
                            if ($total > $maxBytes || $downloaded > $maxBytes) {
                                throw new GeographicException('The geographic response was too large. Please narrow your search.');
                            }
                        },
                    ]);
                $response = $method === 'POST' ? $http->asForm()->post($url, $parameters) : $http->get($url, $parameters);
                if ($response->status() === 429) {
                    $header = $response->header('Retry-After');
                    $seconds = ctype_digit($header) ? (int) $header : max(1, (int) (strtotime($header) - time()));
                    $seconds = min(86400, max(1, $seconds));
                    Cache::put($budget.':next', $now + $seconds, $seconds + 1);
                    throw new GeographicException('The geographic provider is rate limited. Please try again later.', 429, $seconds);
                }
                if ($response->serverError()) {
                    $retry = true;
                } elseif (! $response->successful() || strlen($response->body()) > $maxBytes) {
                    // OSRM documents error codes in HTTP 400 responses, not only HTTP 200.
                    // Let the adapter turn known unreachable/unsupported codes into explicit errors.
                    if ($provider === 'osrm' && $response->status() === 400 && strlen($response->body()) <= $maxBytes
                        && in_array($response->json('code'), ['NoRoute', 'NoTable', 'NoSegment', 'NotImplemented'], true)) {
                        $normalize($response->json());
                    }
                    throw new GeographicException('The geographic provider returned an invalid response. Please try again later.');
                } else {
                    $shape = json_decode($response->body());
                    if (($expectsList && ! is_array($shape)) || (! $expectsList && ! is_object($shape))) {
                        throw new GeographicException('The geographic provider returned invalid geographic data.');
                    }
                    $data = $response->json();
                    if (! is_array($data)) {
                        throw new GeographicException('The geographic provider returned invalid geographic data.');
                    }

                    return $normalize($data);
                }
            } catch (ConnectionException) {
                $retry = true;
            } catch (GeographicException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                // Keep the real cause in the log; travelers only see the generic provider message.
                report($exception);
                throw new GeographicException;
            } finally {
                $lock->release();
            }
            if ($retry && $attempt + 1 < $attempts) {
                Sleep::usleep((int) (max($interval * 1000, min(4000, config('geographic.retry_delay_ms', 1000) * (2 ** $attempt))) * 1000));
            }
        }

        throw new GeographicException;
    }
}
