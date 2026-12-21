<?php

namespace App\Services\Treks;

/**
 * The robots.txt rules that apply to one user agent: the most specific matching group (or "*"),
 * longest-match Allow/Disallow precedence with "*" wildcards and "$" anchors, and Crawl-delay.
 */
final class RobotsPolicy
{
    /** @param list<array{allow: bool, pattern: string}> $rules */
    private function __construct(private array $rules, public readonly ?float $crawlDelay) {}

    public static function allowAll(): self
    {
        return new self([], null);
    }

    public static function denyAll(): self
    {
        return new self([['allow' => false, 'pattern' => '/']], null);
    }

    public static function parse(string $content, string $userAgent): self
    {
        $groups = [];
        $current = null;
        $lastWasAgent = false;
        foreach (preg_split('/\R/', $content) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                if (! $lastWasAgent) {
                    $groups[] = ['agents' => [], 'rules' => [], 'delay' => null];
                    $current = array_key_last($groups);
                }
                $groups[$current]['agents'][] = strtolower($value);
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;
            if ($current === null) {
                continue;
            }
            if (in_array($field, ['allow', 'disallow'], true) && $value !== '') {
                $groups[$current]['rules'][] = ['allow' => $field === 'allow', 'pattern' => $value];
            } elseif ($field === 'crawl-delay' && is_numeric($value)) {
                $groups[$current]['delay'] = (float) $value;
            }
        }

        $token = strtolower(strtok($userAgent, '/ ') ?: $userAgent);
        $chosen = null;
        $specificity = -1;
        foreach ($groups as $group) {
            foreach ($group['agents'] as $agent) {
                $score = $agent === '*' ? 0 : (str_contains($token, $agent) || str_contains($agent, $token) ? strlen($agent) : -1);
                if ($score > $specificity) {
                    [$chosen, $specificity] = [$group, $score];
                }
            }
        }

        return new self($chosen['rules'] ?? [], $chosen['delay'] ?? null);
    }

    public function allows(string $pathWithQuery): bool
    {
        $best = null;
        foreach ($this->rules as $rule) {
            if ($this->matches($rule['pattern'], $pathWithQuery)
                && ($best === null || strlen($rule['pattern']) > strlen($best['pattern'])
                    || (strlen($rule['pattern']) === strlen($best['pattern']) && $rule['allow']))) {
                $best = $rule;
            }
        }

        return $best === null || $best['allow'];
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $regex = preg_quote($anchored ? substr($pattern, 0, -1) : $pattern, '#');
        $regex = '#^'.str_replace('\*', '.*', $regex).($anchored ? '$' : '').'#';

        return (bool) preg_match($regex, $path);
    }
}
