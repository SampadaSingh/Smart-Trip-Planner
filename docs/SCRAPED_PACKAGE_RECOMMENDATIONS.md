# Package recommendations

The `/packages` page ranks the published packages for each visitor. It is separate from itinerary generation: it creates no trip or itinerary, and the planner does not read its scores, views or saves. (The planner has its own, limited use of package names; see [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md#published-packages-as-evidence).)

## What the page shows

- **Recommended for you:** 9 packages, each with a reason. Guests and travellers without a match see "Good places to start".
- **View all packages:** every published package, 24 per page, with the same filters.
- **Search** in package names, regions and the places visited each day.
- **Filters:** type, destination, duration, budget per person (USD), pace and interests.
- **Saved packages:** signed-in travellers can save a package from its page.
- **Source and date** as plain text ("Source: Nepal Himalayan Hiker · Updated 26 Oct 2026"), without a link. The date is the source page's last change, or the import date.

## Ranking (`PackageRecommendationService`)

Filters are applied first. Each remaining package gets a weighted average of what is known about the traveller; unknown factors are left out.

| Factor | Weight | Compared with |
|---|---|---|
| Interests | 35% | Chosen interest filter, else profile interests, else the next trip's |
| Destination | 20% | Next trip; past trips count less |
| Duration | 15% | Next trip, else the usual length of past trips |
| Travel history | 10% | Interests of past trips, visited and saved places, viewed and saved packages |
| Budget | 10% | Budget per traveller, only in the same currency |
| Pace | 10% | Pace filter, next trip or profile; for treks the preferred difficulty |

A saved package gets a bonus. Popularity (views and saves by all travellers) breaks near ties. Packages scoring below 0.45 are not a strong match: they follow the strong ones by popularity, then by remaining fit, then easy and cheap first. At most 3 cards come from one region while others are available.

A package's interests come from its type and from words in its title and days (`config/package_recommendations.php`). A day named after an interest counts fully; one passing mention in its text hardly counts. Pace comes from difficulty: easy is relaxed, moderate is balanced, hard is packed.

## Data

`travel_package_activity` (new table) holds views, last view and save time per traveller and package. It is deleted with the account. Admin and guest views are not recorded. Package facts are cached and rebuilt when a package, an interest or the configuration changes.

## Tests

`PackageRecommendationTest`: different interests, with and without history, next trip, currency, saved and viewed, every filter, popularity fallback, "View all" reaching every package, and separation from the planner. `TravelPackagePagesTest` covers the pages.

## Known limits

- All prices are in USD and most trip budgets in NPR. No exchange rate is guessed, so budget affects ranking only when the currencies match; the filter works in USD.
- Interest matching uses English keywords, so a few packages are missed or matched loosely.
- Popularity starts empty and becomes useful as travellers open and save packages.
- All packages come from one operator.
