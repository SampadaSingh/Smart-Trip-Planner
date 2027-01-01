<?php

namespace App\Http\Controllers;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\TrekkingRoute;
use App\Support\CommonsPhoto;
use Illuminate\View\View;

/** Public home page. Every photo comes from the catalog (`attractions.commons_image_url`). */
class LandingController extends Controller
{
    private const HERO = 'phewa-lake';

    private const TREK_PHOTO = 'suryachaur';

    /** Region cards: the photo to show and the catalog destination each one opens. */
    private const REGIONS = [
        ['name' => 'Kathmandu Valley', 'photo' => 'bhaktapur-durbar-square', 'destination' => 'Kathmandu', 'text' => 'Durbar squares, stupas and old bazaars', 'fallback' => 'images/destinations/kathmandu-durbar-square.jpg'],
        ['name' => 'Pokhara', 'photo' => 'begnas-lake', 'destination' => 'Pokhara', 'text' => 'Lakes below the Annapurnas', 'fallback' => 'images/destinations/pokhara-phewa-lake.jpg'],
        ['name' => 'Chitwan', 'photo' => 'chitwan-national-park', 'destination' => 'Bharatpur', 'text' => 'Jungle and rivers', 'fallback' => null],
        ['name' => 'Janakpur', 'photo' => 'janaki-mandir', 'destination' => 'Janakpur', 'text' => 'Mithila heritage', 'fallback' => null],
    ];

    private const PLACES = ['nyatapola-temple', 'swayambhunath', 'krishna-mandir', 'changu-narayan-temple'];

    private const TREKS = ['everest-base-camp', 'annapurna-base-camp', 'langtang-valley', 'ghorepani-poon-hill', 'mardi-himal'];

    public function __invoke(): View
    {
        $slugs = [self::HERO, self::TREK_PHOTO, ...array_column(self::REGIONS, 'photo'), ...self::PLACES];
        // Slugs repeat across destinations, so keep the first catalog entry of each.
        $attractions = Attraction::with('destination:id,name')->where('is_active', true)->whereNotNull('commons_image_url')
            ->whereIn('slug', $slugs)->orderByDesc('id')->get()->keyBy('slug');
        $destinations = Destination::where('is_active', true)->whereIn('name', array_column(self::REGIONS, 'destination'))
            ->orderByDesc('id')->pluck('id', 'name');
        $photo = fn (string $slug, int $width): ?string => CommonsPhoto::url($attractions->get($slug)?->commons_image_url, $width);

        return view('pages.landing', [
            'heroImage' => $photo(self::HERO, CommonsPhoto::FULL) ?? asset('images/destinations/pokhara-phewa-lake.jpg'),
            'trekImage' => $photo(self::TREK_PHOTO, CommonsPhoto::WIDE),
            'regions' => collect(self::REGIONS)->map(fn (array $region) => [
                'name' => $region['name'],
                'text' => $region['text'],
                'image' => $photo($region['photo'], CommonsPhoto::WIDE) ?? ($region['fallback'] ? asset($region['fallback']) : null),
                'url' => route('geographic.explore', array_filter(['destination_id' => $destinations->get($region['destination'])])),
            ])->whereNotNull('image')->values(),
            'places' => collect(self::PLACES)->map(fn (string $slug) => $attractions->get($slug))->filter()->map(fn (Attraction $place) => [
                'name' => $place->name,
                'city' => $place->destination?->name,
                'image' => CommonsPhoto::url($place->commons_image_url, CommonsPhoto::LARGE),
                'url' => route('geographic.places.show', $place),
            ])->values(),
            'treks' => TrekkingRoute::where('is_active', true)->whereIn('slug', self::TREKS)->get()
                ->sortBy(fn (TrekkingRoute $route) => array_search($route->slug, self::TREKS, true))->values(),
        ]);
    }
}
