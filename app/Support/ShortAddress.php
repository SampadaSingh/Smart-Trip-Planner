<?php

namespace App\Support;

/**
 * "Kalanki, कलंकी, Kathmandu-14, Kathmandu Metropolitan City, …, 44614, Nepal" → "Kalanki, Kathmandu".
 * For display only: the stored address and coordinates are never changed.
 */
final class ShortAddress
{
    public static function from(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,،]/u', $address) ?: []), fn ($part) => $part !== ''
            && ! preg_match('/^(?:nepal|नेपाल)$|^[\p{Nd}\s-]{4,}$|(?:\sprovince|प्रदेश)$/iu', $part)));
        if (count($parts) <= 2) {
            return $parts ? implode(', ', $parts) : trim($address);
        }
        $name = array_shift($parts);
        if (preg_match('/^\p{Nd}+[\p{L}]?$/u', $name)) {
            $name .= ' '.array_shift($parts);
        }
        // Nominatim repeats a name in Nepali or English beside the other; stay with the script the address starts in.
        $devanagari = fn (string $text) => (bool) preg_match('/\p{Devanagari}/u', $text);
        $pool = array_values(array_filter($parts, fn ($part) => $devanagari($part) === $devanagari($name))) ?: $parts;
        $locality = null;
        foreach ([
            '/^(.+?)\s*(?:\s(?:sub-?metropolitan city|metropolitan city|rural municipality|municipality)|उपमहानगरपालिका|महानगरपालिका|नगरपालिका|गाउँपालिका)$/iu',
            '/^(.+?)\s*(?:\sdistrict|जिल्ला)$/iu',
            '/^(.+?)\s*-\s*\p{Nd}+$/u',
        ] as $pattern) {
            foreach ($pool as $part) {
                if (preg_match($pattern, $part, $match)) {
                    $locality = $match[1];
                    break 2;
                }
            }
        }
        $locality ??= end($pool);

        return mb_strtolower($locality) === mb_strtolower($name) ? $name : $name.', '.$locality;
    }

    /** Shortens known addresses where they appear inside a longer label, such as "Transport estimate: A → B". */
    public static function within(?string $text, array $addresses): ?string
    {
        $addresses = array_values(array_unique(array_filter($addresses)));
        usort($addresses, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($addresses as $address) {
            $text = $text === null ? null : str_replace($address, self::from($address), $text);
        }

        return $text;
    }
}
