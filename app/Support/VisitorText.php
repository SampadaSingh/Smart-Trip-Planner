<?php

namespace App\Support;

/**
 * Keeps place text to what a visitor can use. Imported and typed text sometimes carries notes about the
 * record itself (who checked it, when, from which source) or remarks between map editors; those sentences
 * are left out when the text is read, whichever source it came from. The stored value is not changed.
 */
final class VisitorText
{
    /** A sentence matching any of these is about the record, not about the place. */
    private const RECORD_NOTES = [
        '/\bdemo (assumption|data|value|record)|\bstudent project\b/iu',
        '/\b(not|never) (yet )?(been )?(checked|verified|reviewed|assessed|validated|confirmed)\b|\bunverified\b|\bunreviewed\b/iu',
        '/\b(verified|reviewed|validated|checked|imported|retrieved|surveyed|added|updated|synced) (on|as of|against)\b.*\d{4}/iu',
        '/\b(verification|validation|review|import|readiness) (status|date|note)s?\b|\bneeds review\b|\bdesk review\b/iu',
        '/\b(planning estimate|open ?street ?map|wikidata|geonames|google maps)\b|\bOSM\b/iu',
        '/^(source|sources|fixme|todo|note to mappers?)\s*[:=]/iu',
        '/\b(alt_name|name tag)\b|\bno official recorded name\b|\bposition approximative\b/iu',
    ];

    /** Whole texts that say nothing about the place. */
    private const EMPTY_TEXTS = [
        '/^(field visit|added shrine|new building|it is a house|start|end|arrival|private|class [a-z]|needs maintenance|ward no\.? ?\d+|household:.*)$/iu',
        '/^(this is (a )?)?([A-Z]{2,5}|HTC\/STI\/PMTCT\/OST\/ART)( and [A-Z]{2,5})? (sites?|centre)$/u',
        '/^[A-Z]{2,5}(\/[A-Z]{2,5})+$/u',
        // Only a link, or only a contact number that belongs in the phone field.
        '/^(https?:\/\/|www\.)\S+$/iu',
        '/^((contact|phone|tel|mobile)\s*:?\s*)?[+\d][\d\s,()+-]{6,}$/iu',
        '/^(owner|pro|proprietor)\b[^.]*\d{7,}$/iu',
    ];

    public static function clean(?string $text, ?string $name = null): ?string
    {
        // Hashtags name mapping campaigns, e.g. "#qikpikmp2".
        $text = trim(preg_replace(['/(?<!\S)#[a-z]\w*/iu', '/\s+/u'], ['', ' '], (string) $text) ?? '');
        $sentences = preg_split('/(?<=[.!?।])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $text = implode(' ', array_filter($sentences, fn ($sentence) => ! self::matches($sentence, self::RECORD_NOTES)));

        $bare = trim($text, " \t\n.,;:-\"'");
        if ($bare === '' || self::matches($bare, self::EMPTY_TEXTS) || ($name !== null && mb_strtolower($bare) === mb_strtolower(trim($name)))) {
            return null;
        }

        return $text;
    }

    private static function matches(string $text, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }
}
