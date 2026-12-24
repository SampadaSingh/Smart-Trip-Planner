<?php

namespace App\Services\TravelPackages;

/**
 * Checks and describes remote photo references. Nothing here (or anywhere in the import) requests or
 * downloads an image: a URL is accepted on its form alone, and the visitor's browser loads it.
 */
final class ImageReference
{
    private const EXTENSIONS = ['webp', 'jpg', 'jpeg', 'png', 'avif'];

    /** The URL when it is a plain https image on an allowed host and path; null otherwise. */
    public static function validUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\s"\'<>\\\\]|\.\.|%2e%2e/i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), (array) config('travel_packages.image_hosts'), true)
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port']) && ! isset($parts['fragment'])
            && str_starts_with($path, (string) config('travel_packages.image_path_prefix'))
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)
            ? $url : null;
    }

    /**
     * Splits a published credit such as "A. Person · CC BY-SA 4.0". Text without a recognised licence is
     * kept as the creator, and local storage is then not permitted.
     *
     * @return array{creator: ?string, license: ?string, license_url: ?string, local_storage_permitted: bool}
     */
    public static function credit(?string $text): array
    {
        $text = trim((string) $text);
        $creator = $text;
        $license = null;
        if (preg_match('/^(?:(.*?)\s*·\s*)?((?:CC[ -]?(?:BY|0)\b|Public domain|PDM\b)[^·]*)$/iu', $text, $match)) {
            [$creator, $license] = [trim($match[1]), trim($match[2])];
        }
        $url = null;
        $open = false;
        if ($license !== null) {
            if (preg_match('/^CC[ -]BY((?:-(?:SA|NC|ND))*)\s+(\d\.\d)(?:\s+([a-z]{2}))?$/i', $license, $match)) {
                $url = 'https://creativecommons.org/licenses/by'.strtolower($match[1]).'/'.$match[2].'/'.(isset($match[3]) ? strtolower($match[3]).'/' : '');
                $open = ! preg_match('/-(NC|ND)/i', $match[1]);
            } elseif (preg_match('/^CC[ -]?0/i', $license)) {
                $url = 'https://creativecommons.org/publicdomain/zero/1.0/';
                $open = true;
            } elseif (preg_match('/^(Public domain|PDM)/i', $license)) {
                $open = true;
            }
        }

        return ['creator' => $creator === '' ? null : mb_substr($creator, 0, 255), 'license' => $license === null ? null : mb_substr($license, 0, 60),
            'license_url' => $url, 'local_storage_permitted' => $open];
    }
}
