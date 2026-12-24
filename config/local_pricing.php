<?php

/*
 * Estimated per-person prices for Nepali travellers, used only for a package that has no local price entered.
 *
 * These are starting assumptions, not quotes. Review them with a local operator and edit them here.
 * - Tours: checked 2026-12-23 against one Nepali-labelled listing, NPR 7,500-9,000 for a 3-day Pokhara
 *   package (https://www.hikingannapurna.com/pokhara-tour-package).
 * - Treks: no Nepali-labelled package price was found. The range is set at or below the daily cost of a
 *   published budget breakdown that does not name a nationality (https://www.nepaldatabase.com/
 *   annapurna-base-camp-trek-cost-2026-complete-budget-breakdown-saving-tips).
 */
return [
    // Package type => [low, high] NPR per person per day. A type not listed is never estimated.
    'per_day' => [
        'trek' => [3000, 5000],
        'tour' => [2500, 3000],
        'cultural_tour' => [2500, 3000],
    ],

    // Not estimated: a daily rate is badly wrong when these words describe the package.
    'exclude' => ['helicopter', 'heli', 'flight', 'luxury', 'peak', 'climbing', 'expedition', 'tibet', 'lhasa', 'bhutan'],
];
