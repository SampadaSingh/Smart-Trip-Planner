<?php

namespace App\Support;

/**
 * The address of a resized Wikimedia Commons photo.
 *
 * The catalog keeps `Special:FilePath` links. They pass through an uncached redirect page that is slow and often
 * unavailable, so pages use the image server's own address, which is made from the file name.
 */
final class CommonsPhoto
{
    public const CARD = 500;

    public const LARGE = 960;

    public const WIDE = 1280;

    public const FULL = 1920;

    private const FILE_PATH = '/wiki/Special:FilePath/';

    /** Use one of the widths above: the image server refuses others. Addresses outside Commons are returned unchanged. */
    public static function url(?string $url, int $width = self::CARD): ?string
    {
        if (blank($url)) {
            return null;
        }
        if (! str_contains($url, self::FILE_PATH) || str_contains($url, '?')) {
            return $url;
        }
        $name = str_replace(' ', '_', rawurldecode(substr($url, strpos($url, self::FILE_PATH) + strlen(self::FILE_PATH))));
        // These formats get a different thumbnail name, so they keep the redirect.
        if (! preg_match('/\.(jpe?g|png|gif)$/i', $name)) {
            return $url.'?width='.$width;
        }
        $name = mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
        $hash = md5($name);
        $file = rawurlencode($name);

        return "https://upload.wikimedia.org/wikipedia/commons/thumb/{$hash[0]}/".substr($hash, 0, 2)."/{$file}/{$width}px-{$file}";
    }
}
