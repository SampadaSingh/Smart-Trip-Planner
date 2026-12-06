<?php

namespace App\Services\Geographic;

use Illuminate\Support\Str;
use Normalizer;

class PlaceNameNormalizer
{
    private const DEVANAGARI_CONSONANTS = [
        'क' => 'k', 'ख' => 'kh', 'ग' => 'g', 'घ' => 'gh', 'ङ' => 'ng',
        'च' => 'ch', 'छ' => 'chh', 'ज' => 'j', 'झ' => 'jh', 'ञ' => 'ny',
        'ट' => 't', 'ठ' => 'th', 'ड' => 'd', 'ढ' => 'dh', 'ण' => 'n',
        'त' => 't', 'थ' => 'th', 'द' => 'd', 'ध' => 'dh', 'न' => 'n',
        'प' => 'p', 'फ' => 'ph', 'ब' => 'b', 'भ' => 'bh', 'म' => 'm',
        'य' => 'y', 'र' => 'r', 'ल' => 'l', 'व' => 'w', 'श' => 'sh',
        'ष' => 'sh', 'स' => 's', 'ह' => 'h',
        'क़' => 'q', 'ख़' => 'kh', 'ग़' => 'gh', 'ज़' => 'z', 'ड़' => 'r',
        'ढ़' => 'rh', 'फ़' => 'f', 'य़' => 'y',
    ];

    private const DEVANAGARI_INDEPENDENT_VOWELS = [
        'अ' => 'a', 'आ' => 'aa', 'इ' => 'i', 'ई' => 'ee', 'उ' => 'u', 'ऊ' => 'oo',
        'ऋ' => 'ri', 'ए' => 'e', 'ऐ' => 'ai', 'ओ' => 'o', 'औ' => 'au', 'अं' => 'am',
    ];

    private const DEVANAGARI_MATRAS = [
        'ा' => 'a', 'ि' => 'i', 'ी' => 'i', 'ु' => 'u', 'ू' => 'u',
        'ृ' => 'ri', 'े' => 'e', 'ै' => 'ai', 'ो' => 'o', 'ौ' => 'au',
        'ॅ' => 'e', 'ॉ' => 'o',
    ];

    private const DEVANAGARI_DIGITS = [
        '०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4',
        '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9',
    ];

    public function normalizeWhitespace(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($text, Normalizer::FORM_C);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        }

        $text = str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}"], ["'", "'", '"', '"', '-', '-'], $text);
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return $text;
    }

    public function canonicalName(string $text): string
    {
        $clean = $this->normalizeWhitespace($text);
        if ($clean === '') {
            return '';
        }

        // Repair obvious all-lowercase ASCII names while preserving intentional mixed casing or Devanagari.
        if (preg_match('/^[a-z0-9\s\-\.\'\/&,()]+$/', $clean) && $clean === strtolower($clean)) {
            return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
        }

        return $clean;
    }

    public function isSyntheticFallbackName(?string $name): bool
    {
        if ($name === null) {
            return true;
        }
        $trimmed = $this->normalizeWhitespace($name);
        if ($trimmed === '') {
            return true;
        }

        return (bool) preg_match('/^(?:osm\s+(?:node|way|relation)\s+\d+|unnamed(?:\s+place)?|unknown(?:\s+place)?)$/i', $trimmed);
    }

    public function containsDevanagari(string $text): bool
    {
        return (bool) preg_match('/[\x{0900}-\x{097F}]/u', $text);
    }

    public function devanagariToLatin(string $text): string
    {
        $text = $this->normalizeWhitespace($text);
        if ($text === '' || ! $this->containsDevanagari($text)) {
            return $text;
        }

        // Normalize common Nepali compound words before generic syllable parsing.
        $text = strtr($text, [
            'काठमाडौँ' => 'Kathmandu',
            'काठमाडौं' => 'Kathmandu',
            'स्वयम्भू' => 'Swayambhu',
            'स्वयम्भु' => 'Swayambhu',
            'बौद्ध' => 'Boudha',
            'पशुपति' => 'Pashupati',
            'भक्तपुर' => 'Bhaktapur',
            'ललितपुर' => 'Lalitpur',
            'पाटन' => 'Patan',
            'पोखरा' => 'Pokhara',
        ]);

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $count = count($chars);

        for ($i = 0; $i < $count; $i++) {
            $ch = $chars[$i];
            $next = $chars[$i + 1] ?? null;

            if ($next === '़' && isset(self::DEVANAGARI_CONSONANTS[$ch.$next])) {
                $ch .= $next;
                $i++;
                $next = $chars[$i + 1] ?? null;
            }

            if (isset(self::DEVANAGARI_DIGITS[$ch])) {
                $out .= self::DEVANAGARI_DIGITS[$ch];

                continue;
            }

            if (isset(self::DEVANAGARI_INDEPENDENT_VOWELS[$ch])) {
                $out .= self::DEVANAGARI_INDEPENDENT_VOWELS[$ch];

                continue;
            }

            if (isset(self::DEVANAGARI_CONSONANTS[$ch])) {
                $base = self::DEVANAGARI_CONSONANTS[$ch];
                if ($next === '्') {
                    $out .= $base;
                    $i++;

                    continue;
                }
                if ($next !== null && isset(self::DEVANAGARI_MATRAS[$next])) {
                    $out .= $base.self::DEVANAGARI_MATRAS[$next];
                    $i++;

                    continue;
                }
                // Apply schwa deletion at word boundaries (e.g. मन्दिर -> mandir).
                $isWordEnd = $next === null || preg_match('/[\s\p{P}]/u', $next) === 1;
                $out .= $base.($isWordEnd ? '' : 'a');

                continue;
            }

            if (isset(self::DEVANAGARI_MATRAS[$ch])) {
                $out .= self::DEVANAGARI_MATRAS[$ch];

                continue;
            }

            if ($ch === 'ं' || $ch === 'ँ') {
                $out .= 'n';

                continue;
            }

            if ($ch === 'ः') {
                $out .= 'h';

                continue;
            }

            if ($ch === '्') {
                continue;
            }

            if ($ch === '।' || $ch === '॥') {
                $out .= '.';

                continue;
            }

            $out .= $ch;
        }

        return $this->normalizeWhitespace($out);
    }

    public function normalize(?string $text): string
    {
        return $this->normalizeForComparison($text);
    }

    public function normalizeForComparison(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $latin = $this->devanagariToLatin($text);
        $ascii = Str::ascii($latin);
        $lower = strtolower($ascii);
        $cleaned = preg_replace('/[^a-z0-9]+/', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');
    }

    public function transliterationKey(?string $text): string
    {
        $normalized = $this->normalizeForComparison($text);
        if ($normalized === '') {
            return '';
        }

        $tokens = array_map(function (string $token): string {
            $token = strtr($token, [
                'ph' => 'f',
                'v' => 'w',
                'z' => 'j',
                'q' => 'k',
            ]);

            $token = preg_replace([
                '/^swoy/',
                '/^sway/',
                '/baud+h/',
                '/boud+h/',
                '/ee/',
                '/oo/',
                '/aa/',
                '/ou/',
                '/au/',
                '/ow/',
                '/sh/',
                '/chh/',
                '/([a-z])\1+/',
            ], [
                'sway',
                'sway',
                'boudh',
                'boudh',
                'i',
                'u',
                'a',
                'o',
                'o',
                'o',
                's',
                'ch',
                '$1',
            ], $token) ?? $token;

            // Common Nepali-English lexical variations
            $lexical = [
                'darbar' => 'durbar',
                'mandeer' => 'mandir',
                'mandir' => 'mandir',
                'temple' => 'mandir',
                'stoopa' => 'stupa',
                'chok' => 'chok',
                'chowk' => 'chok',
                'bazaar' => 'bazar',
                'gaon' => 'gaun',
                'kunda' => 'kund',
                'pokharee' => 'pokhari',
                'marga' => 'marg',
                'tole' => 'tol',
                'tol' => 'tol',
            ];

            return $lexical[$token] ?? $token;
        }, explode(' ', $normalized));

        return implode(' ', array_filter($tokens, fn ($t) => $t !== ''));
    }

    public function similarity(?string $a, ?string $b): float
    {
        $normA = $this->normalizeForComparison($a);
        $normB = $this->normalizeForComparison($b);
        if ($normA === '' || $normB === '') {
            return 0.0;
        }
        if ($normA === $normB) {
            return 1.0;
        }

        $keyA = $this->transliterationKey($a);
        $keyB = $this->transliterationKey($b);
        if ($keyA !== '' && $keyA === $keyB) {
            return 0.96;
        }

        $maxLen = max(strlen($keyA), strlen($keyB));
        if ($maxLen === 0) {
            return 0.0;
        }
        $compactA = str_replace(' ', '', $keyA);
        $compactB = str_replace(' ', '', $keyB);
        if ($compactA !== '' && $compactA === $compactB) {
            return 0.94;
        }
        $compactLen = max(strlen($compactA), strlen($compactB));
        $compactScore = $compactLen > 0
            ? 1.0 - (levenshtein(substr($compactA, 0, 255), substr($compactB, 0, 255)) / min(255, $compactLen))
            : 0.0;
        $distanceScore = max(
            $compactScore,
            1.0 - (levenshtein(substr($keyA, 0, 255), substr($keyB, 0, 255)) / min(255, $maxLen))
        );

        $tokensA = array_unique(explode(' ', $keyA));
        $tokensB = array_unique(explode(' ', $keyB));
        $union = count(array_unique(array_merge($tokensA, $tokensB)));
        $jaccard = $union > 0 ? count(array_intersect($tokensA, $tokensB)) / $union : 0.0;

        return round(max($distanceScore, ($distanceScore * 0.55) + ($jaccard * 0.45)), 4);
    }

    public function slug(?string $name, string $fallback = 'place'): string
    {
        if ($name === null) {
            return $fallback;
        }
        $latin = $this->devanagariToLatin($name);
        $slug = Str::slug($latin);

        return $slug !== '' ? $slug : $fallback;
    }

    public function hasInconsistentCapitalization(string $name): bool
    {
        $trimmed = $this->normalizeWhitespace($name);
        if ($trimmed === '' || $this->containsDevanagari($trimmed) || $this->isSyntheticFallbackName($trimmed)) {
            return false;
        }

        // Flag all-lowercase multi-character or ALL-CAPS multi-word names (ignoring short acronyms like ATM/UNESCO)
        if ($trimmed === strtolower($trimmed) && strlen($trimmed) >= 4 && preg_match('/[a-z]/', $trimmed)) {
            return true;
        }
        if ($trimmed === strtoupper($trimmed) && str_word_count($trimmed) >= 2 && strlen($trimmed) >= 8) {
            return true;
        }

        return false;
    }
}
