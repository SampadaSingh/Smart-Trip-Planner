<?php

/*
 * Festivals and holidays that can change a trip. Nepal's festivals follow the lunar calendar and the
 * government had not published its 2027 holiday notice when these were collected (2026-12-29), so they
 * are expected dates. Source: https://www.amazingkathmandu.com/nepal-festival-calendar/ with Dashain,
 * Tihar and the spring dates compared against other travel calendars. Review every year.
 *
 * Each entry: name, first day, last day, towns (empty = nationwide), level and advice.
 * Levels: "closures" (holiday: offices, shops or sights may close and transport fills up),
 * "crowds" (busy streets and sites).
 */
$valley = ['Kathmandu', 'Lalitpur', 'Bhaktapur'];

return [
    'covered_until' => '2027-12-31',
    'events' => [
        ['Tamu Lhosar (Gurung New Year)', '2026-12-30', '2026-12-30', [], 'closures', 'Public holiday, celebrated mainly by Gurung communities.'],
        ['Maghe Sankranti', '2027-01-15', '2027-01-15', [], 'closures', 'Public holiday with crowds at river confluences and temples.'],
        ['Sonam Lhosar (Tamang New Year)', '2027-02-07', '2027-02-07', [], 'closures', 'Public holiday; Boudhanath is especially busy.'],
        ['Maha Shivaratri', '2027-03-06', '2027-03-06', [], 'closures', 'Very large crowds at Shiva temples, above all around Pashupatinath.'],
        ['Gyalpo Lhosar (Tibetan New Year)', '2027-03-09', '2027-03-09', [], 'closures', 'Public holiday; Boudhanath and Swayambhunath are busy.'],
        ['Holi (hills)', '2027-03-21', '2027-03-21', [...$valley, 'Pokhara', 'Dhulikhel', 'Tansen', 'Baglung'], 'closures', 'Coloured powder and water in the streets; many shops close and transport is limited.'],
        ['Holi (Terai)', '2027-03-22', '2027-03-22', ['Bharatpur', 'Janakpur', 'Biratnagar', 'Birtamod', 'Kohalpur', 'Hetauda', 'Dharan'], 'closures', 'Coloured powder and water in the streets; many shops close and transport is limited.'],
        ['Ghode Jatra', '2027-04-06', '2027-04-06', $valley, 'closures', 'Kathmandu Valley holiday with a horse parade at Tundikhel.'],
        ['Bisket Jatra', '2027-04-10', '2027-04-18', ['Bhaktapur'], 'crowds', 'Chariot festival; Bhaktapur’s squares and lanes get very crowded.'],
        ['Nepali New Year', '2027-04-14', '2027-04-14', [], 'closures', 'Public holiday; popular sights are busy.'],
        ['Rato Machhindranath Jatra begins', '2027-05-10', '2027-05-10', ['Lalitpur'], 'crowds', 'Chariot processions can block streets in Patan for several weeks.'],
        ['Buddha Jayanti', '2027-05-20', '2027-05-20', [], 'closures', 'Public holiday; stupas and monasteries are crowded.'],
        ['Janai Purnima', '2027-08-17', '2027-08-17', [], 'closures', 'Public holiday with crowds at Shiva temples and Kumbheshwar.'],
        ['Gai Jatra', '2027-08-18', '2027-08-18', $valley, 'closures', 'Kathmandu Valley holiday with street processions.'],
        ['Krishna Janmashtami', '2027-08-25', '2027-08-25', [], 'closures', 'Public holiday; Krishna temples have long queues.'],
        ['Teej', '2027-09-03', '2027-09-03', [], 'crowds', 'Women’s festival with long queues at Shiva temples.'],
        ['Indra Jatra', '2027-09-14', '2027-09-21', ['Kathmandu'], 'crowds', 'Eight days of processions around Kathmandu Durbar Square, with a valley holiday.'],
        ['Dashain', '2027-09-30', '2027-10-14', [], 'closures', 'Nepal’s biggest festival. Around the main days (about 6–11 October) offices, many shops and some sights close. Book buses and flights early.'],
        ['Tihar', '2027-10-27', '2027-10-31', [], 'closures', 'Festival of lights. Many businesses close, especially 29–31 October, and travel is busy.'],
        ['Chhath', '2027-11-04', '2027-11-04', [], 'closures', 'Public holiday; riverbanks and ponds are crowded, above all in the Terai.'],
        ['Vivah Panchami', '2027-12-03', '2027-12-03', ['Janakpur'], 'crowds', 'Huge pilgrim crowds at Janaki Mandir; book accommodation early.'],
        ['Yomari Punhi and Udhauli', '2027-12-13', '2027-12-13', [], 'closures', 'Public holiday for Newar and Kirat harvest festivals.'],
        ['Tamu Lhosar (Gurung New Year)', '2027-12-30', '2027-12-30', [], 'closures', 'Public holiday, celebrated mainly by Gurung communities.'],
    ],
];
