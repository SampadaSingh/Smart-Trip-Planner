<?php

namespace Database\Seeders;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\Place;
use App\Models\PlaceAlias;
use App\Models\PlaceMedia;
use App\Models\User;
use App\Services\Geographic\DataQualityScoreService;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\NepalBoundaryValidator;
use App\Services\Geographic\PlaceNameNormalizer;
use App\Services\Geographic\SourcePlacePromotionService;
use App\Services\Geographic\SourcePrecedenceService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

class NepalVerifiedCatalogSeeder extends Seeder
{
    private const REVIEW_DATE = '2026-12-03';

    public function run(
        SourcePlacePromotionService $promoter,
        SourcePrecedenceService $precedence,
        PlanningReadinessService $readiness,
        DataQualityScoreService $scores,
        PlaceNameNormalizer $normalizer,
        NepalBoundaryValidator $boundary,
        GeographicCatalogService $catalog
    ): void {
        $admin = $this->resolveAdminUser();

        $this->normalizeKathmanduCountryTypo($boundary);
        $categories = $this->seedCategories();
        $tags = $this->seedInterestTags();
        $destinations = $this->enrichDestinations($admin, $precedence, $normalizer);
        $this->enrichExistingCuratedAttractions($admin, $destinations, $tags, $precedence, $readiness, $normalizer);
        $this->promoteAndVerifyTierAAttractions($admin, $destinations, $categories, $tags, $promoter, $precedence, $readiness, $normalizer);
        $this->promoteTierBLandmarks($admin, $destinations, $categories, $tags, $promoter, $precedence, $normalizer);
        $this->enrichImportedChitwanNationalPark($admin, $tags, $normalizer);

        $scores->recomputeAll();
        $catalog->invalidate();

        $this->command?->info('Nepal verified catalog enrichment and attraction promotion complete.');
    }

    private function resolveAdminUser(): User
    {
        $admin = User::where('role', 'admin')->where('is_active', true)->orderBy('id')->first();
        if ($admin === null) {
            throw new RuntimeException('An active administrator account is required to record provenance and review history.');
        }

        return $admin;
    }

    private function normalizeKathmanduCountryTypo(NepalBoundaryValidator $boundary): void
    {
        // Fix OSM source tag typo where KK Super Mart inside Kathmandu (27.7136259, 85.3033231) was tagged MY.
        Place::where('osm_type', 'node')
            ->where('osm_id', 4845138310)
            ->where('country_code', '!=', 'NP')
            ->get()
            ->each(function (Place $place) use ($boundary): void {
                if ($boundary->isWithinNepal((float) $place->latitude, (float) $place->longitude)) {
                    $place->update(['country_code' => 'NP']);
                }
            });
    }

    /**
     * @return array<string, AttractionCategory>
     */
    private function seedCategories(): array
    {
        $definitions = [
            'parks-and-gardens' => ['name' => 'Parks and gardens', 'description' => 'Urban gardens, botanical spaces, and landscaped public parks.'],
            'museums' => ['name' => 'Museums', 'description' => 'National, historical, cultural, and specialist museums.'],
            'heritage-and-monuments' => ['name' => 'Heritage & monuments', 'description' => 'Historic palaces, monuments, stupas, and UNESCO monument zones.'],
            'temples-and-religious-sites' => ['name' => 'Temples & religious sites', 'description' => 'Living Hindu temples, Buddhist monasteries, gompas, and sacred precincts.'],
            'viewpoints' => ['name' => 'Viewpoints', 'description' => 'Scenic Himalayan ridgelines, sunrise terraces, and valley lookouts.'],
            'lakes-and-natural-sites' => ['name' => 'Lakes & natural sites', 'description' => 'Lakes, waterfalls, limestone caves, and river gorges.'],
            'wildlife-and-conservation' => ['name' => 'Wildlife & conservation', 'description' => 'National parks, conservation areas, and wildlife habitats.'],
            'palaces-and-cultural-squares' => ['name' => 'Palaces & cultural squares', 'description' => 'Historic Malla and Rana palace complexes and traditional Newar courtyards.'],
        ];

        $map = [];
        foreach ($definitions as $slug => $attrs) {
            $category = AttractionCategory::firstOrCreate(
                ['slug' => $slug],
                ['name' => $attrs['name'], 'description' => $attrs['description'], 'is_active' => true]
            );
            if (! $category->is_active || blank($category->description)) {
                $category->update(['is_active' => true, 'description' => $category->description ?: $attrs['description']]);
            }
            $map[$slug] = $category;
        }

        return $map;
    }

    /**
     * @return array<string, InterestTag>
     */
    private function seedInterestTags(): array
    {
        $definitions = [
            'garden-design' => ['name' => 'Gardens and landscape design', 'description' => 'Designed gardens, courtyards, and quiet botanical grounds.'],
            'mountaineering-history' => ['name' => 'Mountaineering history', 'description' => 'Himalayan climbing heritage, expeditions, and alpine culture.'],
            'cultural-heritage' => ['name' => 'Cultural heritage & UNESCO', 'description' => 'UNESCO monument zones, living traditions, and historic urban centres.'],
            'architecture-woodcraft' => ['name' => 'Architecture & Newar woodcraft', 'description' => 'Pagoda shrines, carved timber windows, brick courtyards, and stonework.'],
            'spiritual-pilgrimage' => ['name' => 'Spiritual & pilgrimage sites', 'description' => 'Major Hindu and Buddhist shrines, monasteries, and pilgrimage centres.'],
            'mountain-panoramas' => ['name' => 'Mountain panoramas & sunrise', 'description' => 'High vantage points overlooking Himalayan ranges and valleys.'],
            'lakes-and-boating' => ['name' => 'Lakes, caves & scenic nature', 'description' => 'Freshwater lakes, waterfalls, karst caves, and riverside walks.'],
            'wildlife-and-safari' => ['name' => 'Wildlife & conservation parks', 'description' => 'Protected reserves, biodiversity sanctuaries, and zoological parks.'],
            'history-and-museums' => ['name' => 'History, art & local museums', 'description' => 'Museum collections covering Nepalese art, royal history, and ethnography.'],
            'himalayan-culture' => ['name' => 'Himalayan & high-valley culture', 'description' => 'Trans-Himalayan gompas, walled towns, and mountain ethnic heritage.'],
        ];

        $map = [];
        foreach ($definitions as $slug => $attrs) {
            $tag = InterestTag::firstOrCreate(
                ['slug' => $slug],
                ['name' => $attrs['name'], 'description' => $attrs['description'], 'is_active' => true]
            );
            if (! $tag->is_active || blank($tag->description)) {
                $tag->update(['is_active' => true, 'description' => $tag->description ?: $attrs['description']]);
            }
            $map[$slug] = $tag;
        }

        return $map;
    }

    /**
     * @return array<string, Destination>
     */
    private function enrichDestinations(User $admin, SourcePrecedenceService $precedence, PlaceNameNormalizer $normalizer): array
    {
        $records = [
            'kathmandu-np' => [
                'province' => 'Bagmati',
                'district' => 'Kathmandu',
                'municipality' => 'Kathmandu Metropolitan City',
                'official_website' => 'https://kathmandu.gov.np/',
                'authority_reference' => 'Kathmandu Metropolitan City (mayor@kathmandu.gov.np, +977-1-4231481)',
                'wikidata_id' => 'Q3037',
                'geonames_id' => 1283240,
                'description' => 'Capital metropolitan city of Nepal at roughly 1,400 m in Kathmandu Valley, home to UNESCO-listed temple precincts, historic Newar neighbourhoods, and national museums.',
                'best_season_notes' => 'October–November and March–April offer clearest skies and mild daytime temperatures; December–February mornings are chilly; June–August brings monsoon rain.',
                'aliases' => ['काठमाडौँ', 'Kathmandu Metropolitan City', 'Kantipur'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c8/Kathmandu_Avion_01.JPG/960px-Kathmandu_Avion_01.JPG', 'https://commons.wikimedia.org/wiki/File:Kathmandu_Avion_01.JPG', 'Royonx', 'CC0', 'http://creativecommons.org/publicdomain/zero/1.0/deed.en', 'Aerial view of Kathmandu Valley'),
            ],
            'pokhara-np' => [
                'province' => 'Gandaki',
                'district' => 'Kaski',
                'municipality' => 'Pokhara Metropolitan City',
                'official_website' => 'https://www.pokharamun.gov.np/',
                'authority_reference' => 'Pokhara Metropolitan City / Pokhara Tourism (info@pokharamun.gov.np)',
                'wikidata_id' => 'Q6640',
                'geonames_id' => 1282898,
                'description' => 'Lakeside metropolitan city in Gandaki Province beneath the Annapurna and Machhapuchhre massif, centred around Phewa and Begnas lakes.',
                'best_season_notes' => 'October–December and February–April give the sharpest Annapurna visibility; summer monsoon brings heavy rainfall.',
                'aliases' => ['पोखरा', 'Pokhara Metropolitan City'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/5/5b/Pokhara1.JPG/960px-Pokhara1.JPG', 'https://commons.wikimedia.org/wiki/File:Pokhara1.JPG', 'जनक राज भट्ट', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Pokhara valley and Himalayan backdrop'),
            ],
            'lalitpur-np' => [
                'province' => 'Bagmati',
                'district' => 'Lalitpur',
                'municipality' => 'Lalitpur Metropolitan City',
                'official_website' => 'https://lmc.gov.np/en/',
                'authority_reference' => 'Lalitpur Metropolitan City (info@lmc.gov.np, 01-5422563)',
                'wikidata_id' => 'Q6647',
                'geonames_id' => 1282931,
                'description' => 'Historic city of fine arts and Newar metalcraft south of the Bagmati River, famous for Patan Durbar Square, Patan Museum, and ancient Buddhist viharas.',
                'best_season_notes' => 'Best visited October–November and March–April; walkable heritage core year-round.',
                'aliases' => ['ललितपुर', 'Patan', 'Yala', 'Lalitpur Metropolitan City'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/4/48/Patan-Palastplatz-14-Tauben-2013-gje.jpg/960px-Patan-Palastplatz-14-Tauben-2013-gje.jpg', 'https://commons.wikimedia.org/wiki/File:Patan-Palastplatz-14-Tauben-2013-gje.jpg', 'Gerd Eichmann', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Patan Durbar Square in Lalitpur'),
            ],
            'bhaktapur-np' => [
                'province' => 'Bagmati',
                'district' => 'Bhaktapur',
                'municipality' => 'Bhaktapur Municipality',
                'official_website' => 'https://www.bhaktapurmun.gov.np/',
                'authority_reference' => 'Bhaktapur Municipality (info@bhaktapurmun.gov.np, +977-01-6613957)',
                'wikidata_id' => 'Q843138',
                'geonames_id' => 1283617,
                'description' => 'Preserved medieval Newar city in eastern Kathmandu Valley known for brick-paved squares, five-tiered Nyatapola Temple, pottery squares, and Changu Narayan ridge nearby.',
                'best_season_notes' => 'Dry autumn and spring months (October–May) suit walking tours across the pedestrian heritage core.',
                'aliases' => ['भक्तपुर', 'Bhadgaon', 'Khwopa'],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/b/bc/Early_morning_view_of_Bhaktapur_Durbar_Square.jpg', 'https://commons.wikimedia.org/wiki/File:Early_morning_view_of_Bhaktapur_Durbar_Square.jpg', 'Bikrampratapsingh', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Early morning view of Bhaktapur Durbar Square'),
            ],
            'dhulikhel-np' => [
                'province' => 'Bagmati',
                'district' => 'Kavrepalanchok',
                'municipality' => 'Dhulikhel Municipality',
                'official_website' => 'https://dhulikhelmun.gov.np/en/',
                'authority_reference' => 'Dhulikhel Municipality (info@dhulikhelmun.gov.np, 011-490324)',
                'wikidata_id' => 'Q576437',
                'geonames_id' => 1283448,
                'description' => 'Hillside Newar town 30 km east of Kathmandu linking eastern Himalayan viewpoints, Chandeshwori shrine, and the hilltop Namo Buddha monastery ridge.',
                'best_season_notes' => 'Clear mornings from October–March yield wide views across Langtang and Jugal Himal.',
                'aliases' => ['धुलिखेल', 'Dhulikhel Municipality'],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/a/ac/Dhulikhel1.png', 'https://commons.wikimedia.org/wiki/File:Dhulikhel1.png', 'User:Mdipua', 'CC BY-SA 3.0', 'http://creativecommons.org/licenses/by-sa/3.0/', 'Dhulikhel hillside and mountain panorama'),
            ],
            'bharatpur-np' => [
                'province' => 'Bagmati',
                'district' => 'Chitwan',
                'municipality' => 'Bharatpur Metropolitan City',
                'official_website' => 'https://bharatpurmun.gov.np/',
                'authority_reference' => 'Bharatpur Metropolitan City (info@bharatpurmun.gov.np, +977-056-511467)',
                'wikidata_id' => 'Q250220',
                'geonames_id' => 1283613,
                'description' => 'Inner-Terai metropolitan gateway to Chitwan National Park, Rapti and Narayani river wetlands, Sauraha Tharu culture, and Devghat pilgrimage confluence.',
                'best_season_notes' => 'October–March offers comfortable 15–25 °C safari weather; April–June is hot; July–September monsoon restricts park tracks.',
                'aliases' => ['भरतपुर', 'Narayanghat'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/6/61/Narayanghat.JPG/960px-Narayanghat.JPG', 'https://commons.wikimedia.org/wiki/File:Narayanghat.JPG', 'Krish Dulal', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Narayanghat riverside in Bharatpur'),
            ],
            'janakpur-np' => [
                'province' => 'Madhesh',
                'district' => 'Dhanusha',
                'municipality' => 'Janakpurdham Sub-Metropolitan City',
                'official_website' => 'https://www.janakpurmun.gov.np/en',
                'authority_reference' => 'Janakpurdham Sub-Metropolitan City (info@janakpurdham.gov.np, +977-041-520520)',
                'wikidata_id' => 'Q378649',
                'geonames_id' => 1283318,
                'description' => 'Historic Mithila cultural capital in Madhesh Province, renowned for the marble-and-dome Janaki Mandir, sacred ponds, and Mithila folk art.',
                'best_season_notes' => 'October–March avoids peak Terai summer heat and aligns with major Ram Navami and Vivah Panchami festivals.',
                'aliases' => ['जनकपुर', 'जनकपुरधाम', 'Janakpurdham'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/1e/Janak_Chowk%2CJanakpur-September_22%2C_2016-7602.jpg/960px-Janak_Chowk%2CJanakpur-September_22%2C_2016-7602.jpg', 'https://commons.wikimedia.org/wiki/File:Janak_Chowk,Janakpur-September_22,_2016-7602.jpg', 'Bijay chaurasia', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Janak Chowk in Janakpurdham'),
            ],
            'dharan-np' => [
                'province' => 'Koshi',
                'district' => 'Sunsari',
                'municipality' => 'Dharan Sub-Metropolitan City',
                'official_website' => 'https://dharanmun.gov.np/en',
                'authority_reference' => 'Dharan Sub-Metropolitan City (info@dharan.gov.np, 025-570407)',
                'wikidata_id' => 'Q8254',
                'geonames_id' => 1283460,
                'description' => 'Foothill city in Sunsari District below the Mahabharat Range, known for Budha Subba, Dantakali, and Pindeshwari shrines and as a trail gateway to eastern hills.',
                'best_season_notes' => 'October–April brings pleasant temperatures in the Siwalik foothills.',
                'aliases' => ['धरान', 'Dharan Bazar'],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/1/1b/Dharan.jpg', 'https://commons.wikimedia.org/wiki/File:Dharan.jpg', 'Kaushik (WT-shared)', 'CC BY-SA 1.0', 'https://creativecommons.org/licenses/by-sa/1.0', 'Dharan town view'),
            ],
            'biratnagar-np' => [
                'province' => 'Koshi',
                'district' => 'Morang',
                'municipality' => 'Biratnagar Metropolitan City',
                'official_website' => 'https://www.biratnagarmun.gov.np/',
                'authority_reference' => 'Biratnagar Metropolitan City (info@biratnagarmun.gov.np, 021-577388)',
                'wikidata_id' => 'Q8247',
                'geonames_id' => 1283582,
                'description' => 'Capital of Koshi Province and major eastern Terai industrial and transport hub near Koshi Tappu and eastern Nepal shrines.',
                'best_season_notes' => 'November–February offers cool, dry Terai plains weather.',
                'aliases' => ['विराटनगर', 'Biratnagar Metropolitan City'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/0/0f/Aerial_View_of_Biratnagar-IMG_8813.jpg/960px-Aerial_View_of_Biratnagar-IMG_8813.jpg', 'https://commons.wikimedia.org/wiki/File:Aerial_View_of_Biratnagar-IMG_8813.jpg', 'Bijay Chaurasia', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Aerial view of Biratnagar'),
            ],
            'hetauda-np' => [
                'province' => 'Bagmati',
                'district' => 'Makwanpur',
                'municipality' => 'Hetauda Sub-Metropolitan City',
                'official_website' => 'https://hetaudamun.gov.np/',
                'authority_reference' => 'Hetauda Sub-Metropolitan City (info@hetaudamun.gov.np, +977-057-520377)',
                'wikidata_id' => 'Q11285',
                'geonames_id' => 1283339,
                'description' => 'Capital of Bagmati Province in Makwanpur Valley at the meeting point of Tribhuvan and East–West highways, bordering Parsa National Park.',
                'best_season_notes' => 'October–March offers mild daytime weather for parks and nearby Parsa reserve visits.',
                'aliases' => ['हेटौँडा', 'हेटौंडा', 'Hetauda Sub-Metropolitan City'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/b/bd/Hetauda_002.JPG/960px-Hetauda_002.JPG', 'https://commons.wikimedia.org/wiki/File:Hetauda_002.JPG', 'Sadmadd', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Hetauda city vista'),
            ],
            'nepalgunj-np' => [
                'province' => 'Lumbini',
                'district' => 'Banke',
                'municipality' => 'Nepalgunj Sub-Metropolitan City',
                'official_website' => 'https://nepalgunjmun.gov.np/en',
                'authority_reference' => 'Nepalgunj Sub-Metropolitan City (info@nepalgunjmun.gov.np, 081-536338)',
                'wikidata_id' => 'Q1025462',
                'geonames_id' => 6941099,
                'description' => 'Western Terai commercial hub in Banke District and pilgrimage centre around Bageshwori Temple, connecting to Bardiya and Banke national parks.',
                'best_season_notes' => 'November–March brings cool winter mornings and pleasant afternoons; April–June sees extreme plains heat.',
                'aliases' => ['नेपालगञ्ज', 'Nepalganj'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/e/e9/Nepalgunj_skyline.jpg/960px-Nepalgunj_skyline.jpg', 'https://commons.wikimedia.org/wiki/File:Nepalgunj_skyline.jpg', 'Rabin Karki', 'CC BY 3.0', 'https://creativecommons.org/licenses/by/3.0', 'Nepalgunj city skyline'),
            ],
            'dhangadhi-np' => [
                'province' => 'Sudurpashchim',
                'district' => 'Kailali',
                'municipality' => 'Dhangadhi Sub-Metropolitan City',
                'official_website' => 'https://dhangadhimun.gov.np/en',
                'authority_reference' => 'Dhangadhi Sub-Metropolitan City (info@dhangadhimun.gov.np, 091-590690)',
                'wikidata_id' => 'Q1446993',
                'geonames_id' => 1283467,
                'description' => 'Temporary capital and urban hub of Sudurpashchim Province in Kailali District, featuring Behada Baba and Nainadevi temples and access toward Shuklaphanta.',
                'best_season_notes' => 'October–March offers the coolest, driest climate in the far-western Terai.',
                'aliases' => ['धनगढी', 'Dhangadhi Sub-Metropolitan City'],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/5/5f/Dhangadhi_dt.jpg', 'https://commons.wikimedia.org/wiki/File:Dhangadhi_dt.jpg', 'Jarinnp', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Downtown Dhangadhi'),
            ],
            'tansen-np' => [
                'province' => 'Lumbini',
                'district' => 'Palpa',
                'municipality' => 'Tansen Municipality',
                'official_website' => 'https://tansenmun.gov.np/',
                'authority_reference' => 'Tansen Municipality (info@tansenmun.gov.np, 075-520109)',
                'wikidata_id' => 'Q1499762',
                'geonames_id' => 1282714,
                'description' => 'Historic hill town of Palpa overlooking Srinagar ridge and the Kali Gandaki valley, famous for Newar-style lanes, Amar Narayan Temple, and riverside Rani Mahal.',
                'best_season_notes' => 'October–April offers crisp hill breezes and views toward Dhaulagiri and Annapurna.',
                'aliases' => ['तानसेन', 'Palpa Tansen'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/3/3a/Tansen_at_sunset%2C_Palpa%2C_Nepal.jpg/960px-Tansen_at_sunset%2C_Palpa%2C_Nepal.jpg', 'https://commons.wikimedia.org/wiki/File:Tansen_at_sunset,_Palpa,_Nepal.jpg', 'Vyacheslav Argenberg', 'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0', 'Tansen hill town at sunset'),
            ],
            'besisahar-np' => [
                'province' => 'Gandaki',
                'district' => 'Lamjung',
                'municipality' => 'Besisahar Municipality',
                'official_website' => 'https://besishaharmun.gov.np/en',
                'authority_reference' => 'Besisahar Municipality (besishaharmunicipality@gmail.com, +977-66-520150)',
                'wikidata_id' => 'Q829880',
                'geonames_id' => null,
                'description' => 'District headquarters of Lamjung in the Marshyangdi river valley and historic gateway for the Annapurna Circuit and Lamjung Durbar hill heritage.',
                'best_season_notes' => 'October–November and March–April are peak trekking and clear-sky travel windows.',
                'aliases' => ['बेसीशहर', 'बेंसीसहर', 'Besi Sahar'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/6/65/Besi_Sahar.JPG/960px-Besi_Sahar.JPG', 'https://commons.wikimedia.org/wiki/File:Besi_Sahar.JPG', 'Dmitry A. Mottl', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Besisahar in the Marshyangdi valley'),
            ],
            'beni-np' => [
                'province' => 'Gandaki',
                'district' => 'Myagdi',
                'municipality' => 'Beni Municipality',
                'official_website' => 'https://benimun.gov.np/en',
                'authority_reference' => 'Beni Municipality (info@benimun.gov.np, 069-520120)',
                'wikidata_id' => 'Q2096921',
                'geonames_id' => 1283638,
                'description' => 'Confluence town of the Kali Gandaki and Myagdi rivers and headquarters of Myagdi District, gateway to Galeshwar Dham and Dhaulagiri trails.',
                'best_season_notes' => 'October–November and March–May bring dry mountain roads and clear hill weather.',
                'aliases' => ['बेनी', 'Beni Bazaar'],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/8/81/Beni_Bazaar.jpeg', 'https://commons.wikimedia.org/wiki/File:Beni_Bazaar.jpeg', 'Dilip Raj Baral', 'CC0', 'http://creativecommons.org/publicdomain/zero/1.0/deed.en', 'Beni Bazaar confluence town in Myagdi'),
            ],
            'baglung-np' => [
                'province' => 'Gandaki',
                'district' => 'Baglung',
                'municipality' => 'Baglung Municipality',
                'official_website' => 'https://www.baglungmun.gov.np/en',
                'authority_reference' => 'Baglung Municipality (baglungmun@gmail.com, 068-520306)',
                'wikidata_id' => 'Q1659597',
                'geonames_id' => 1283711,
                'description' => 'Mid-hill town above the Kali Gandaki gorge in Gandaki Province, home to the revered Baglung Kalika Bhagawati shrine and Panchakot ridge.',
                'best_season_notes' => 'October–April and Chaite Dashain / Bada Dashain seasons draw major regional visits.',
                'aliases' => ['बागलुङ', 'बाग्लुङ', 'Baglung Bazaar'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/f/f6/Sicht_auf_Baglung_von_einem_H%C3%BCgel_in_der_N%C3%A4he.jpg/960px-Sicht_auf_Baglung_von_einem_H%C3%BCgel_in_der_N%C3%A4he.jpg', 'https://commons.wikimedia.org/wiki/File:Sicht_auf_Baglung_von_einem_H%C3%BCgel_in_der_N%C3%A4he.jpg', 'Albert Magellan', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Hilltop view over Baglung town'),
            ],
            'lo-manthang-np' => [
                'province' => 'Gandaki',
                'district' => 'Mustang',
                'municipality' => 'Lo Manthang Rural Municipality',
                'official_website' => 'https://lomanthangmun.gov.np/',
                'authority_reference' => 'Lo Manthang Rural Municipality, Upper Mustang',
                'wikidata_id' => 'Q2603964',
                'geonames_id' => null,
                'description' => 'Historic walled capital of Upper Mustang on the Tibetan plateau at ~3,800 m, preserving mud-brick monasteries, ancient royal palace, and cave heritage. Restricted-area permit rules apply to foreign travelers.',
                'best_season_notes' => 'April–October (including rain-shadow summer months) when high passes remain snow-free; winters are severely cold.',
                'aliases' => ['लोमान्थाङ', 'Lomanthang', 'Mustang Walled City'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/1a/The_Walled_City_of_Lo_Manthang.jpg/960px-The_Walled_City_of_Lo_Manthang.jpg', 'https://commons.wikimedia.org/wiki/File:The_Walled_City_of_Lo_Manthang.jpg', 'Megaurab09', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Walled settlement of Lo Manthang in Upper Mustang'),
            ],
            'damak-np' => [
                'province' => 'Koshi',
                'district' => 'Jhapa',
                'municipality' => 'Damak Municipality',
                'official_website' => 'https://www.damakmun.gov.np/en',
                'authority_reference' => 'Damak Municipality (info@damakmun.gov.np, 023-597000)',
                'wikidata_id' => 'Q1458001',
                'geonames_id' => null,
                'description' => 'Eastern Terai municipality in Jhapa District along the East–West Highway between the Ratuwa and Mawa rivers.',
                'best_season_notes' => 'November–March offers mild winter temperatures and clear eastern mornings.',
                'aliases' => ['दमक', 'Damak Municipality'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/15/Damak_Landscape.jpg/960px-Damak_Landscape.jpg', 'https://commons.wikimedia.org/wiki/File:Damak_Landscape.jpg', 'Aaryan.Adhikari2', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Damak landscape in Jhapa'),
            ],
            'birtamod-np' => [
                'province' => 'Koshi',
                'district' => 'Jhapa',
                'municipality' => 'Birtamode Municipality',
                'official_website' => 'https://www.birtamodmun.gov.np/en/node/4',
                'authority_reference' => 'Birtamode Municipality (info@birtamodmun.gov.np, 023-597007)',
                'wikidata_id' => 'Q4916985',
                'geonames_id' => null,
                'description' => 'Fast-growing eastern Terai commercial crossroads in Jhapa District connecting Kakarbhitta border, Ilam tea hills, and Biratnagar.',
                'best_season_notes' => 'October–March offers comfortable plains travel and connections up into Ilam.',
                'aliases' => ['बिर्तामोड', 'Birtamode'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/7/70/Birtamode_city_of_jhapa_district5.JPG/960px-Birtamode_city_of_jhapa_district5.JPG', 'https://commons.wikimedia.org/wiki/File:Birtamode_city_of_jhapa_district5.JPG', 'BRPever', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Birtamode city in Jhapa District'),
            ],
            'kohalpur-np' => [
                'province' => 'Lumbini',
                'district' => 'Banke',
                'municipality' => 'Kohalpur Municipality',
                'official_website' => 'https://kohalpurmun.gov.np/en',
                'authority_reference' => 'Kohalpur Municipality (info@kohalpurmun.gov.np, +977-81-540009)',
                'wikidata_id' => 'Q3416596',
                'geonames_id' => 6254851,
                'description' => 'Strategic East–West and Ratna Highway junction municipality in Banke District bordering Banke National Park 16 km north of Nepalgunj.',
                'best_season_notes' => 'November–March offers mild, dry conditions near Banke National Park.',
                'aliases' => ['कोहलपुर', 'Kohalpur Chauraha'],
                'media' => null,
            ],
            'jomsom-np' => [
                'province' => 'Gandaki',
                'district' => 'Mustang',
                'municipality' => 'Gharapjhong Rural Municipality',
                'official_website' => 'https://gharapjhongmun.gov.np/',
                'authority_reference' => 'Gharapjhong Rural Municipality, Jomsom, Mustang',
                'wikidata_id' => 'Q1702717',
                'geonames_id' => 7910491,
                'description' => 'Wind-swept trans-Himalayan headquarters of Mustang District at ~2,740 m along the Kali Gandaki gorge, gateway to Kagbeni, Muktinath, and Upper Mustang.',
                'best_season_notes' => 'March–May and September–November bring crisp mountain skies; rain-shadow location remains relatively dry in summer.',
                'aliases' => ['जोमसोम', 'Dzongsam', 'Gharapjhong'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/cb/Mustang_jomsom.jpg/960px-Mustang_jomsom.jpg', 'https://commons.wikimedia.org/wiki/File:Mustang_jomsom.jpg', 'Utsab Raj Giri', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Jomsom in the Kali Gandaki valley, Mustang'),
            ],
        ];

        $map = [];
        foreach ($records as $slug => $data) {
            $dest = Destination::where('slug', $slug)->first();
            if ($dest === null) {
                continue;
            }

            $updates = [
                'canonical_name' => $dest->name,
                'province' => $data['province'],
                'district' => $data['district'],
                'municipality' => $data['municipality'],
                'official_website' => $data['official_website'],
                'authority_reference' => $data['authority_reference'],
                'wikidata_id' => $data['wikidata_id'],
                'geonames_id' => $data['geonames_id'],
                'description' => $data['description'],
                'best_season_notes' => $data['best_season_notes'],
                'verification_source' => 'Official Nepal Municipal Websites, Wikidata & GeoNames Verification',
                'verified_at' => $dest->verified_at ?? Carbon::parse(self::REVIEW_DATE),
                'status' => 'verified',
                'readiness_status' => 'verified',
                'last_human_reviewed_at' => Carbon::parse(self::REVIEW_DATE),
                'reviewed_by_user_id' => $admin->id,
                'data_source' => $dest->data_source ?: 'osm',
                'source_license' => $dest->source_license ?: 'ODbL-1.0',
            ];
            if ($data['media'] !== null && blank($dest->hero_image)) {
                $updates['hero_image'] = $data['media']['source_url'];
            }

            $dest->forceFill($updates)->save();

            if ($data['media'] !== null) {
                $this->syncMedia(null, $dest->id, $data['media'], $admin);
            }
            $this->syncAliases('destination', $dest->id, $dest->name, $data['aliases'], 'official_authority', $normalizer);
            $precedence->recordCuratedProvenance(
                $dest,
                ['province', 'district', 'municipality', 'official_website', 'authority_reference', 'wikidata_id', 'geonames_id', 'description', 'best_season_notes'],
                $admin,
                $data['authority_reference']
            );

            $map[$slug] = $dest->fresh();
        }

        return $map;
    }

    /**
     * @param  array<string, Destination>  $destinations
     * @param  array<string, InterestTag>  $tags
     */
    private function enrichExistingCuratedAttractions(
        User $admin,
        array $destinations,
        array $tags,
        SourcePrecedenceService $precedence,
        PlanningReadinessService $readiness,
        PlaceNameNormalizer $normalizer
    ): void {
        // 1. Garden of Dreams (id=1 / way/85650618) - preserve all reviewed fields!
        $garden = Attraction::where('osm_type', 'way')->where('osm_id', 85650618)->first()
            ?? Attraction::where('slug', 'garden-of-dreams-kathmandu')->first();
        if ($garden) {
            $garden->forceFill([
                'short_description' => $garden->short_description ?: 'Restored neo-classical Kaiser Mahal courtyard garden in central Kathmandu.',
                'visitor_notes' => $garden->visitor_notes ?: 'Quiet walled garden adjacent to Thamel with amphitheatre, fountains, and Kaiser Cafe seating.',
                'wikidata_id' => $garden->wikidata_id ?: 'Q5522383',
                'local_name' => $garden->local_name ?: 'स्वप्न बगैंचा',
                'fee_verified_at' => $garden->fee_verified_at ?? Carbon::parse('2026-12-02'),
                'phone' => $garden->phone ?: '+977-01-4525340',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'no',
                'readiness_status' => 'published',
                'reviewed_by_user_id' => $garden->reviewed_by_user_id ?? $admin->id,
            ])->save();
            $garden->tags()->syncWithoutDetaching([
                $tags['garden-design']->id => ['weight' => '1.0000'],
                $tags['cultural-heritage']->id => ['weight' => '0.6000'],
            ]);
            $this->syncMedia(
                $garden->id,
                null,
                $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/0/00/Kathmandu-Garden_of_Dreams-04-Amphitheater-2013-gje.jpg/960px-Kathmandu-Garden_of_Dreams-04-Amphitheater-2013-gje.jpg', 'https://commons.wikimedia.org/wiki/File:Kathmandu-Garden_of_Dreams-04-Amphitheater-2013-gje.jpg', 'Gerd Eichmann', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Garden of Dreams amphitheater pavilion, Kathmandu'),
                $admin
            );
            $this->syncAliases('attraction', $garden->id, $garden->name, ['स्वप्न बगैंचा', 'Swapna Bagaicha', 'Kaiser Mahal Garden'], 'human_review', $normalizer);
            $precedence->recordCuratedProvenance($garden, ['short_description', 'visitor_notes', 'wikidata_id', 'phone', 'entrance_fee', 'opening_hours', 'latitude', 'longitude'], $admin, 'Garden of Dreams Development Committee');
            $this->assertReady($garden->fresh(), $readiness);
        }

        // 2. International Mountain Museum (id=2 / node/10187727281) - preserve all reviewed fields!
        $imm = Attraction::where('osm_type', 'node')->where('osm_id', 10187727281)->first()
            ?? Attraction::where('slug', 'international-mountain-museum-pokhara')->first();
        if ($imm) {
            $imm->forceFill([
                'short_description' => $imm->short_description ?: 'Nepal Mountaineering Association museum dedicated to Himalayan peaks, climbing expeditions, and mountain peoples.',
                'visitor_notes' => $imm->visitor_notes ?: 'Features indoor exhibition halls, climbing gear from historic 8,000 m ascents, and outdoor landscaped grounds.',
                'wikidata_id' => $imm->wikidata_id ?: 'Q28183979',
                'local_name' => $imm->local_name ?: 'अन्तर्राष्ट्रिय पर्वतीय सङ्ग्रहालय',
                'fee_verified_at' => $imm->fee_verified_at ?? Carbon::parse('2026-12-02'),
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'readiness_status' => 'published',
                'reviewed_by_user_id' => $imm->reviewed_by_user_id ?? $admin->id,
            ])->save();
            $imm->tags()->syncWithoutDetaching([
                $tags['mountaineering-history']->id => ['weight' => '1.0000'],
                $tags['history-and-museums']->id => ['weight' => '0.8000'],
                $tags['himalayan-culture']->id => ['weight' => '0.7000'],
            ]);
            $this->syncMedia(
                $imm->id,
                null,
                $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/8/85/International_Mountain_Museum_gate%2C_Pokhara.jpg/960px-International_Mountain_Museum_gate%2C_Pokhara.jpg', 'https://commons.wikimedia.org/wiki/File:International_Mountain_Museum_gate,_Pokhara.jpg', 'Anup Sadi', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'International Mountain Museum gate in Pokhara'),
                $admin
            );
            $this->syncAliases('attraction', $imm->id, $imm->name, ['अन्तर्राष्ट्रिय पर्वतीय सङ्ग्रहालय', 'IMM Pokhara'], 'human_review', $normalizer);
            $precedence->recordCuratedProvenance($imm, ['short_description', 'visitor_notes', 'wikidata_id', 'entrance_fee', 'opening_hours', 'latitude', 'longitude'], $admin, 'Nepal Mountaineering Association / IMM');
            $this->assertReady($imm->fresh(), $readiness);
        }
    }

    /**
     * Tier-A attractions: EVERY fee, schedule, coordinate, and accessibility note verified from official/NTB/Pokhara Tourism/museum sources.
     *
     * @param  array<string, Destination>  $destinations
     * @param  array<string, AttractionCategory>  $categories
     * @param  array<string, InterestTag>  $tags
     */
    private function promoteAndVerifyTierAAttractions(
        User $admin,
        array $destinations,
        array $categories,
        array $tags,
        SourcePlacePromotionService $promoter,
        SourcePrecedenceService $precedence,
        PlanningReadinessService $readiness,
        PlaceNameNormalizer $normalizer
    ): void {
        $items = [
            [
                'osm' => ['way', 913170315],
                'destination' => 'kathmandu-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Pashupatinath Temple',
                'local_name' => 'पशुपतिनाथको मन्दिर',
                'subcategory' => 'hindu_temple',
                'wikidata_id' => 'Q380384',
                'geonames_id' => 1282932,
                'ntb_reference' => 'NTB-KTM-PASHUPATI',
                'short_description' => 'UNESCO-listed sacred Shiva temple complex along the Bagmati River in eastern Kathmandu.',
                'description' => 'One of South Asia’s holiest Hindu shrines dedicated to Lord Pashupati (Shiva), encircled by 518 temples, courtyards, and riverbank cremation ghats along the Bagmati River.',
                'visitor_notes' => 'Main inner sanctum courtyard is restricted to Hindus; all visitors may tour the broader 246-hectare precinct and view evening Bagmati Aarti from the eastern ghats. Dress modestly and remove shoes before shrine precincts.',
                'address' => 'Pashupati Nath Road, Kathmandu 44600, Nepal',
                'website' => 'https://pashupati.gov.np/',
                'phone' => '+977-01-4470340',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Planning allowance of 90 minutes to walk the river terraces, outer courtyards, and Guhyeshwari approach.',
                'entrance_fee' => '1000.00',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Nepal Tourism Board heritage fee schedule: NPR 1,000 per day per entry for foreign and SAARC visitors (Indian and Nepali nationals free). https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees',
                'indoor_outdoor' => 'both',
                'accessibility_notes' => 'Stone stairways descend to the Bagmati riverbanks and terraces; uneven historic flagstones restrict step-free wheelchair movement.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Pashupati Area Development Trust publishes daily opening hours 04:00 AM to 09:00 PM. https://pashupati.gov.np/',
                'weekly_hours' => $this->uniformWeek('04:00', '21:00'),
                'source_name' => 'Pashupati Area Development Trust / NTB',
                'source_url' => 'https://pashupati.gov.np/',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.9000', 'architecture-woodcraft' => '0.7000'],
                'aliases' => ['पशुपतिनाथको मन्दिर', 'पशुपतिनाथ', 'Pashupati Temple'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/2/2c/2023_January_night_aarti_at_Pashupatinath_Temple%2C_Kathmandu_02.jpg/960px-2023_January_night_aarti_at_Pashupatinath_Temple%2C_Kathmandu_02.jpg', 'https://commons.wikimedia.org/wiki/File:2023_January_night_aarti_at_Pashupatinath_Temple,_Kathmandu_02.jpg', 'Chainwit.', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Evening Bagmati aarti at Pashupatinath Temple'),
            ],
            [
                'osm' => ['way', 56688296],
                'destination' => 'kathmandu-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Boudhanath Stupa',
                'local_name' => 'बौद्धनाथ स्तूप',
                'subcategory' => 'stupa',
                'wikidata_id' => 'Q889902',
                'geonames_id' => null,
                'ntb_reference' => 'NTB-KTM-BOUDHA',
                'short_description' => 'Nepal’s largest spherical Buddhist stupa and heart of Tibetan Buddhist life in Kathmandu.',
                'description' => 'UNESCO World Heritage mandala stupa along the historic Kathmandu–Tibet trade corridor, surrounded by prayer wheels, monasteries, and a brick-paved circular kora.',
                'visitor_notes' => 'Always walk clockwise around the stupa and keep prayer wheels on your right. Ticket counters operate primarily during daylight hours while the plaza stays accessible 24 hours.',
                'address' => 'Boudha Sadak, Kathmandu 44600, Nepal',
                'website' => 'https://kathmandu.gov.np/en/heritages',
                'phone' => '+977-01-4589257',
                'estimated_visit_minutes' => 75,
                'duration_source_notes' => 'Allow 75 minutes for clockwise kora circumambulation and visiting surrounding courtyard gompas.',
                'entrance_fee' => '400.00',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Nepal Tourism Board heritage fee schedule: NPR 400 for foreign and Chinese nationals, NPR 100 for SAARC nationals, free for Nepalis and children under 10. https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Ground-level paved kora ring is largely flat and usable with assistance; upper whitewashed stupa terraces require steep stone steps.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Kathmandu Metropolitan City heritage directory lists Boudhanath Stupa open 24 hours. https://kathmandu.gov.np/en/heritages',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Kathmandu Metropolitan City / NTB',
                'source_url' => 'https://kathmandu.gov.np/en/heritages',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.9500', 'himalayan-culture' => '0.7500'],
                'aliases' => ['बौद्धनाथ स्तूप', 'Boudha Stupa', 'Bauddhanath'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/4/4d/Boudhanath_stupa_%2C_Kathmandu%2C_Nepal.jpg/960px-Boudhanath_stupa_%2C_Kathmandu%2C_Nepal.jpg', 'https://commons.wikimedia.org/wiki/File:Boudhanath_stupa_,_Kathmandu,_Nepal.jpg', 'Sumitbhatt222', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Boudhanath Stupa in Kathmandu'),
            ],
            [
                'osm' => ['way', 201223707],
                'destination' => 'kathmandu-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Swayambhunath Stupa',
                'local_name' => 'स्वयम्भूनाथ',
                'subcategory' => 'stupa',
                'wikidata_id' => 'Q12946982',
                'geonames_id' => 1282738,
                'ntb_reference' => 'NTB-KTM-SWAYAMBHU',
                'short_description' => 'Ancient hilltop Buddhist stupa overlooking Kathmandu Valley, dating back to the 5th century.',
                'description' => 'UNESCO-listed sacred complex atop a forested hillock 3 km west of central Kathmandu, featuring gilded spires painted with Buddha eyes, Harati Devi temple, and panoramic valley vistas.',
                'visitor_notes' => 'Keep food bags zipped around hilltop macaques. Walk clockwise around the main stupa and shrines.',
                'address' => 'Swayambhu Hill, Kathmandu 44600, Nepal',
                'website' => 'https://kathmandu.gov.np/en/heritages',
                'phone' => '+977-01-4281889',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes including hilltop climb or approach, main stupa circuit, and valley overlook.',
                'entrance_fee' => '200.00',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Nepal Tourism Board heritage fee schedule: NPR 200 for foreign and Chinese nationals, NPR 50 for SAARC nationals, free for Nepalis and children under 10. https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Eastern pilgrim ascent involves ~365 steep stone stairs (inaccessible for wheelchairs); a motor road reaches near the western upper entrance though courtyard stones are uneven.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'no',
                'wheelchair_accessible' => 'no',
                'hours_source_notes' => 'Kathmandu Metropolitan City heritage directory lists Swayambhunath open 24 hours. https://kathmandu.gov.np/en/heritages',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Kathmandu Metropolitan City / NTB',
                'source_url' => 'https://kathmandu.gov.np/en/heritages',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.9500', 'mountain-panoramas' => '0.6500'],
                'aliases' => ['स्वयम्भूनाथ', 'Swayambhu', 'Monkey Temple'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/4/4d/Swayambhu%2C_Kathmandu%2C_Nepal.jpg/960px-Swayambhu%2C_Kathmandu%2C_Nepal.jpg', 'https://commons.wikimedia.org/wiki/File:Swayambhu,_Kathmandu,_Nepal.jpg', 'Vyacheslav Argenberg', 'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0', 'Swayambhunath Stupa hilltop complex'),
            ],
            [
                'osm' => ['relation', 21498033],
                'destination' => 'kathmandu-np',
                'category' => 'palaces-and-cultural-squares',
                'name' => 'Kathmandu Durbar Square',
                'local_name' => 'वसन्तपुर दरवार क्षेत्र',
                'subcategory' => 'heritage_square',
                'wikidata_id' => 'Q6122177',
                'geonames_id' => 8410821,
                'ntb_reference' => 'NTB-KTM-DURBAR',
                'short_description' => 'UNESCO World Heritage royal palace square of historic Malla and Shah Kathmandu.',
                'description' => 'Basantapur / Hanuman Dhoka Durbar Square houses historic Malla palace courtyards, Kumari Ghar, Taleju Temple, Jagannath shrines, and Tribhuvan Museum in old Kathmandu.',
                'visitor_notes' => 'Ticket stubs remain valid for same-day re-entry and include Tribhuvan Museum during daytime museum hours; the open heritage square is accessible 24 hours.',
                'address' => 'Basantapur, Kathmandu 44600, Nepal',
                'website' => 'https://kathmandu.gov.np/en/heritages',
                'phone' => '+977-01-5368969',
                'estimated_visit_minutes' => 120,
                'duration_source_notes' => 'Allow 2 hours to explore Hanuman Dhoka courtyards, Kumari Chowk exterior, and museum galleries.',
                'entrance_fee' => '1000.00',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Nepal Tourism Board heritage fee schedule: NPR 1,000 for foreign and Chinese visitors (includes Tribhuvan Museum), NPR 500 BIMSTEC, free for Nepalis and children under 10. https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees',
                'indoor_outdoor' => 'both',
                'accessibility_notes' => 'Street-level paved square is largely level; historic brick palace thresholds and tiered temple steps lack ramps.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Kathmandu Metropolitan City heritage directory lists Kathmandu Durbar Square open 24 hours. https://kathmandu.gov.np/en/heritages',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Kathmandu Metropolitan City / NTB',
                'source_url' => 'https://kathmandu.gov.np/en/heritages',
                'tags' => ['cultural-heritage' => '1.0000', 'architecture-woodcraft' => '0.9500', 'history-and-museums' => '0.8000'],
                'aliases' => ['वसन्तपुर दरवार क्षेत्र', 'Basantapur Durbar Square', 'Hanuman Dhoka Durbar Square'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c1/Kathmandu-Durbar_Square-12-Mini-Vishnu-Pratapamalla-Jagannath-2013-gje.jpg/960px-Kathmandu-Durbar_Square-12-Mini-Vishnu-Pratapamalla-Jagannath-2013-gje.jpg', 'https://commons.wikimedia.org/wiki/File:Kathmandu-Durbar_Square-12-Mini-Vishnu-Pratapamalla-Jagannath-2013-gje.jpg', 'Gerd Eichmann', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Kathmandu Durbar Square shrines'),
            ],
            [
                'osm' => ['node', 2164874168],
                'destination' => 'kathmandu-np',
                'category' => 'museums',
                'name' => 'Narayanhiti Palace Museum',
                'local_name' => 'नारायणहिटी दरबार संग्रहालय',
                'subcategory' => 'museum',
                'wikidata_id' => null,
                'geonames_id' => null,
                'ntb_reference' => null,
                'short_description' => 'Former royal palace of Nepal in central Kathmandu, preserved as a state museum.',
                'description' => 'Opened to the public in 2009, Narayanhiti Palace Museum showcases state reception halls named after Nepal’s districts, royal regalia rooms, and the historic palace grounds.',
                'visitor_notes' => 'Closed Tuesdays, Wednesdays, and Nepali public holidays. Cameras, phones, and bags must be stored in lockers at the gate before entering palace galleries.',
                'address' => 'Durbar Marg, Kathmandu 44600, Nepal',
                'website' => 'https://www.narayanhitipalacemuseum.com/',
                'phone' => '+977-01-5327844',
                'email' => 'info.narayanhiti@gmail.com',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes for security check, locker drop-off, and palace circuit.',
                'entrance_fee' => '1000.00',
                'nepali_entrance_fee' => '200.00',
                'fee_source_notes' => 'Narayanhiti Palace Museum official rates: NPR 1,000 non-SAARC foreign visitors, NPR 500 SAARC/Chinese, NPR 200 Nepali, NPR 50 Nepali student, free under age 9 and seniors. https://www.narayanhitipalacemuseum.com/about/museum-information/',
                'indoor_outdoor' => 'both',
                'accessibility_notes' => 'Palace museum tour crosses multi-level marble corridors and interior stairs; confirm ground-floor assistance directly at +977-01-5327844.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'unknown',
                'hours_source_notes' => 'Official museum information page: Open Thursday–Monday 09:30–14:30; closed Tuesday, Wednesday, and public holidays (supersedes outdated OSM tag). https://www.narayanhitipalacemuseum.com/about/museum-information/',
                'weekly_hours' => $this->customWeek([
                    0 => ['09:30', '14:30'],
                    1 => ['09:30', '14:30'],
                    2 => null,
                    3 => null,
                    4 => ['09:30', '14:30'],
                    5 => ['09:30', '14:30'],
                    6 => ['09:30', '14:30'],
                ]),
                'source_name' => 'Narayanhiti Palace Museum Development Committee',
                'source_url' => 'https://www.narayanhitipalacemuseum.com/about/museum-information/',
                'tags' => ['history-and-museums' => '1.0000', 'cultural-heritage' => '0.8000'],
                'aliases' => ['नारायणहिटी दरबार संग्रहालय', 'Narayanhiti Museum'],
                'media' => null,
            ],
            [
                'osm' => ['way', 136488251],
                'destination' => 'kathmandu-np',
                'category' => 'museums',
                'name' => 'National Museum of Nepal (Chhauni)',
                'local_name' => 'राष्ट्रिय संग्रहालय, छाउनी',
                'subcategory' => 'museum',
                'wikidata_id' => 'Q2157355',
                'geonames_id' => null,
                'ntb_reference' => 'NTB-KTM-CHHAUNI',
                'short_description' => 'Nepal’s oldest national museum below Swayambhunath hill, exhibiting historic arms, coins, sculptures, and Buddhist art.',
                'description' => 'Established in 1928 at Chhauni, the National Museum houses galleries of Licchavi and Malla stone and bronze sculpture, historical weaponry, numismatics, and Nepalese painting.',
                'visitor_notes' => 'Closed Tuesdays and public holidays; half-day hours on Mondays (10:30–14:30). Separate camera and video fees apply at the ticket gate.',
                'address' => 'Chhauni, Kathmandu 44600, Nepal',
                'website' => 'https://nationalmuseum.gov.np/',
                'phone' => '+977-01-5371504',
                'email' => 'nationalmuseum147@gmail.com',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes to tour the Juddha Art Gallery, Buddhist Art Gallery, and Historical Gallery.',
                'entrance_fee' => '150.00',
                'nepali_entrance_fee' => '25.00',
                'fee_source_notes' => 'National Museum official entrance fee page: NPR 150 foreign nationals, NPR 50 SAARC, NPR 25 Nepali, NPR 10 Nepali students (additional still/video camera fees). https://nationalmuseum.gov.np/about-us/entrance-fee-details',
                'indoor_outdoor' => 'indoor',
                'accessibility_notes' => 'Multi-building historic complex with stepped entrances and upper gallery staircases without confirmed lift access.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'no',
                'wheelchair_accessible' => 'no',
                'hours_source_notes' => 'National Museum official hours: Wed–Sun 10:30–16:30, Mon 10:30–14:30, Closed Tuesday and public holidays. https://nationalmuseum.gov.np/about-us/entrance-fee-details',
                'weekly_hours' => $this->customWeek([
                    0 => ['10:30', '16:30'],
                    1 => ['10:30', '14:30'],
                    2 => null,
                    3 => ['10:30', '16:30'],
                    4 => ['10:30', '16:30'],
                    5 => ['10:30', '16:30'],
                    6 => ['10:30', '16:30'],
                ]),
                'source_name' => 'National Museum of Nepal',
                'source_url' => 'https://nationalmuseum.gov.np/about-us/entrance-fee-details',
                'tags' => ['history-and-museums' => '1.0000', 'cultural-heritage' => '0.8500'],
                'aliases' => ['राष्ट्रिय संग्रहालय, छाउनी', 'Chhauni Museum'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/e/e7/Nepal_National_Museum.jpg/960px-Nepal_National_Museum.jpg', 'https://commons.wikimedia.org/wiki/File:Nepal_National_Museum.jpg', 'John Pavelka', 'CC BY 2.0', 'https://creativecommons.org/licenses/by/2.0', 'National Museum of Nepal at Chhauni'),
            ],
            [
                'osm' => ['node', 2230569085],
                'destination' => 'lalitpur-np',
                'category' => 'palaces-and-cultural-squares',
                'name' => 'Patan Durbar Square',
                'local_name' => 'पाटन दरवार क्षेत्र',
                'subcategory' => 'heritage_square',
                'wikidata_id' => 'Q7144236',
                'geonames_id' => null,
                'ntb_reference' => 'NTB-PATAN-DURBAR',
                'short_description' => 'UNESCO World Heritage medieval Newar square famed for Krishna Mandir and carved brick architecture.',
                'description' => 'Historic royal plaza of ancient Lalitpur (Yala), featuring the stone Krishna Mandir, Bhimsen and Vishwanath temples, sunken stone waterspout Tusha Hiti, and Patan Palace.',
                'visitor_notes' => 'Foreigner ticket also includes admission to the Patan Museum inside Keshav Narayan Chowk.',
                'address' => 'Mangal Bazaar, Lalitpur 44700, Nepal',
                'website' => 'https://lmc.gov.np/en/',
                'phone' => '+977-01-5521411',
                'estimated_visit_minutes' => 120,
                'duration_source_notes' => 'Allow 2 hours for temple exterior architecture, palace courtyards, and surrounding lanes.',
                'entrance_fee' => '1000.00',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Nepal Tourism Board heritage fee schedule: NPR 1,000 for foreign nationals (includes Patan Museum), NPR 500 BIMSTEC/Chinese, Nepali free in square (NPR 30 inside Patan Museum). https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Flat brick-paved pedestrian plaza provides easy ground-level circulation; tiered temple plinths and palace doors have steps.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Tourism Nepal government portal lists the public Durbar Square zone open 24 hours; museum courtyards keep daytime hours separately. https://www.tourismnpl.gov.np/LandmarkDetail/1635/Patan%20Durbar%20Square',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Tourism Nepal / NTB / Lalitpur Metropolitan City',
                'source_url' => 'https://www.tourismnpl.gov.np/LandmarkDetail/1635/Patan%20Durbar%20Square',
                'tags' => ['cultural-heritage' => '1.0000', 'architecture-woodcraft' => '1.0000', 'history-and-museums' => '0.7500'],
                'aliases' => ['पाटन दरवार क्षेत्र', 'Mangal Bazaar Durbar Square'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/9/95/Patan_Durbar_Square_at_Night.jpg/960px-Patan_Durbar_Square_at_Night.jpg', 'https://commons.wikimedia.org/wiki/File:Patan_Durbar_Square_at_Night.jpg', 'Bikram Pratap Singh', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Patan Durbar Square in Lalitpur'),
            ],
            [
                'osm' => ['node', 1904110313],
                'destination' => 'lalitpur-np',
                'category' => 'museums',
                'name' => 'Patan Museum',
                'local_name' => 'पाटन सङ्ग्रहालय',
                'subcategory' => 'museum',
                'wikidata_id' => 'Q17013603',
                'geonames_id' => null,
                'ntb_reference' => 'NTB-PATAN-MUSEUM',
                'short_description' => 'Renowned museum of Nepalese bronze, copper, and stone sacred art inside the Malla palace.',
                'description' => 'Housed within the restored Keshav Narayan, Mul, and Sundari courtyards of Patan Palace, Patan Museum exhibits gilt-copper repoussé, lost-wax bronze icons, and Hindu–Buddhist iconography.',
                'visitor_notes' => 'Included in the Patan Durbar Square foreign-national ticket. Note Sundari Chowk closes on Wednesdays; galleries run 08:00–17:30 in winter and extend to 18:30 in summer.',
                'address' => 'Keshav Narayan Chowk, Patan Durbar Square, Lalitpur, Nepal',
                'website' => 'https://www.patanmuseum.gov.np/',
                'phone' => '+977-01-5521492',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes to explore gallery halls, courtyards, and Sundari Chowk sunken bath.',
                'entrance_fee' => '1000.00',
                'nepali_entrance_fee' => '30.00',
                'fee_source_notes' => 'Patan Museum / NTB official fees: NPR 1,000 non-SAARC foreigners, NPR 500 SAARC/Chinese/BIMSTEC, NPR 30 Nepali, NPR 15 student card. https://www.patanmuseum.gov.np/content/35/2020/81731799/',
                'indoor_outdoor' => 'both',
                'accessibility_notes' => 'Ground-level palace courtyards are brick-paved; upper museum gallery rooms are reached via steep traditional wooden palace stairs.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'no',
                'hours_source_notes' => 'Patan Museum official site lists daily hours 08:00–17:30 (extending to 18:30 in summer; Sundari Chowk closed Wed). Conservative verified 08:00–17:30 window used. https://patanmuseum.gov.np/content/36/2020/61667565/',
                'weekly_hours' => $this->uniformWeek('08:00', '17:30'),
                'seasonal_notes' => 'Summer opening hours extend to 18:30 daily; winter hours close at 17:30.',
                'source_name' => 'Patan Museum, Government of Nepal',
                'source_url' => 'https://patanmuseum.gov.np/content/36/2020/61667565/',
                'tags' => ['history-and-museums' => '1.0000', 'architecture-woodcraft' => '0.9500', 'cultural-heritage' => '0.9000'],
                'aliases' => ['पाटन सङ्ग्रहालय', 'Keshav Narayan Chowk Museum'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/9/9f/Patan_museum-Patan_Durbar_Square-2054.jpg/960px-Patan_museum-Patan_Durbar_Square-2054.jpg', 'https://commons.wikimedia.org/wiki/File:Patan_museum-Patan_Durbar_Square-2054.jpg', 'Bijay Chaurasia', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Patan Museum courtyard in Lalitpur'),
            ],
            [
                'osm' => ['way', 52885782],
                'destination' => 'lalitpur-np',
                'category' => 'wildlife-and-conservation',
                'name' => 'Central Zoo (Jawalakhel)',
                'local_name' => 'सदर चिडियाखाना, नेपाल',
                'subcategory' => 'zoo',
                'wikidata_id' => 'Q220043',
                'geonames_id' => null,
                'ntb_reference' => 'NTB-LALITPUR-ZOO',
                'short_description' => 'Nepal’s historic national zoo managed by the National Trust for Nature Conservation in Jawalakhel.',
                'description' => 'Founded in 1932 across 6 hectares in Lalitpur, the Central Zoo houses native Himalayan and Terai mammals, birds, reptiles, and a central boating pond under NTNC management.',
                'visitor_notes' => 'NTNC revised admission fees effective Shrawan 1, 2082 (17 July 2025). Ticket counter closes 17:00 in winter and 18:00 in summer while zoo grounds remain open until 19:00.',
                'address' => 'Jawalakhel, Lalitpur 44700, Nepal',
                'website' => 'https://ntnc.org.np/project/central-zoo',
                'phone' => '+977-01-5428323',
                'estimated_visit_minutes' => 120,
                'duration_source_notes' => 'Allow 2 hours to walk the 6-hectare zoological grounds and central pond path.',
                'entrance_fee' => '2000.00',
                'nepali_entrance_fee' => '250.00',
                'fee_source_notes' => 'NTNC Central Zoo official tariff (effective 17 July 2025): NPR 2,000 foreign adult (1,000 child 4–12), NPR 1,000 SAARC, NPR 250 Nepali adult (150 student). Note older NTB table still displays NPR 1,000. https://ntnc.org.np/project/central-zoo',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Largely flat paved walking paths around the pond and animal enclosures, family- and stroller-friendly.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'NTNC official Central Zoo page: open daily 10:00 AM, ticket counter closes 17:00 winter / 18:00 summer (grounds 19:00). Conservative 10:00–17:00 entry window used. https://ntnc.org.np/project/central-zoo',
                'weekly_hours' => $this->uniformWeek('10:00', '17:00'),
                'seasonal_notes' => 'Ticket office closes at 17:00 in winter and 18:00 in summer.',
                'source_name' => 'National Trust for Nature Conservation (NTNC)',
                'source_url' => 'https://ntnc.org.np/project/central-zoo',
                'tags' => ['wildlife-and-safari' => '1.0000', 'garden-design' => '0.5000'],
                'aliases' => ['सदर चिडियाखाना, नेपाल', 'Jawalakhel Zoo', 'Kathmandu Zoo'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/12/Zoo_Kathmandu_Nepal_%285085903803%29.jpg/960px-Zoo_Kathmandu_Nepal_%285085903803%29.jpg', 'https://commons.wikimedia.org/wiki/File:Zoo_Kathmandu_Nepal_(5085903803).jpg', 'S Pakhrin from DC, USA', 'CC BY 2.0', 'https://creativecommons.org/licenses/by/2.0', 'Central Zoo pond in Jawalakhel, Lalitpur'),
            ],
            [
                'osm' => ['relation', 8202581],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => 'Phewa Lake',
                'local_name' => 'फेवा ताल',
                'subcategory' => 'lake',
                'wikidata_id' => 'Q1192928',
                'geonames_id' => 1282918,
                'ntb_reference' => null,
                'short_description' => 'Pokhara’s iconic freshwater lake reflecting the Annapurna massif and Machhapuchhre.',
                'description' => 'Nepal’s second-largest lake bordering Pokhara Lakeside, known for traditional painted doonga rowboats, waterfront footpaths, and island shrine Tal Barahi.',
                'visitor_notes' => 'Lakeside access is free 24/7; traditional boat rentals charge separate municipal association rates during daylight boating hours (~06:00–18:00).',
                'address' => 'Lakeside, Pokhara 33700, Nepal',
                'website' => 'https://tourism.pokharamun.gov.np/destinations/1',
                'phone' => '+977-61-524457',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes for Lakeside stroll and boat outing toward Tal Barahi or southern shore.',
                'entrance_fee' => '0.00',
                'fee_source_notes' => 'Pokhara Tourism official destination listing confirms Free admission (boat hire charged separately). https://tourism.pokharamun.gov.np/destinations/1',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Paved lakeside promenade offers level barrier-free views; wooden boat piers require stepping across timber ramps.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'yes',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Pokhara Tourism official destination page lists Phewa Lake open 24/7. https://tourism.pokharamun.gov.np/destinations/1',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Pokhara Tourism / Pokhara Metropolitan City',
                'source_url' => 'https://tourism.pokharamun.gov.np/destinations/1',
                'tags' => ['lakes-and-boating' => '1.0000', 'mountain-panoramas' => '0.8500'],
                'aliases' => ['फेवा ताल', 'Fewa Lake', 'Phewa Tal'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/b/bb/Annapurna_Range_and_the_Phewa_Lake.jpg/960px-Annapurna_Range_and_the_Phewa_Lake.jpg', 'https://commons.wikimedia.org/wiki/File:Annapurna_Range_and_the_Phewa_Lake.jpg', 'Saroj Pandey', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Phewa Lake reflecting Annapurna range, Pokhara'),
            ],
            [
                'osm' => ['node', 520698757],
                'destination' => 'pokhara-np',
                'category' => 'viewpoints',
                'name' => 'Sarangkot Viewpoint',
                'local_name' => 'सराङ्गकोट भ्यु प्वाइन्ट',
                'subcategory' => 'viewpoint',
                'wikidata_id' => 'Q906285',
                'geonames_id' => 7960628,
                'ntb_reference' => null,
                'short_description' => 'Premier sunrise and Himalayan ridge viewpoint above Pokhara at ~1,600 m.',
                'description' => 'Hilltop lookout northwest of Pokhara overlooking Dhaulagiri, Annapurna South, Machhapuchhre, Annapurna II, Manaslu, and Phewa Lake far below.',
                'visitor_notes' => 'Arrive 30–45 minutes before sunrise for clear Himalayan alpenglow; accessible by road or Annapurna Cable Car.',
                'address' => 'Sarangkot, Pokhara-18, Kaski, Nepal',
                'website' => 'https://tourism.pokharamun.gov.np/destinations/2',
                'phone' => '+977-61-524457',
                'estimated_visit_minutes' => 75,
                'duration_source_notes' => 'Allow 75 minutes on the summit ridge for sunrise observation and upper terraces.',
                'entrance_fee' => '50.00',
                'fee_source_notes' => 'Pokhara Tourism official destination page lists Sarangkot Viewpoint ticket as NPR 50. https://tourism.pokharamun.gov.np/destinations/2',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Road vehicles reach below the crest; summit tower and viewing decks involve stepped concrete walkways.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'no',
                'hours_source_notes' => 'Pokhara Tourism official destination page lists Sarangkot open 24/7. https://tourism.pokharamun.gov.np/destinations/2',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Pokhara Tourism / Pokhara Metropolitan City',
                'source_url' => 'https://tourism.pokharamun.gov.np/destinations/2',
                'tags' => ['mountain-panoramas' => '1.0000'],
                'aliases' => ['सराङ्गकोट भ्यु प्वाइन्ट', 'Sarangkot Tower'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/f/f6/Sarangkot_%28230032757%29.jpeg/960px-Sarangkot_%28230032757%29.jpeg', 'https://commons.wikimedia.org/wiki/File:Sarangkot_(230032757).jpeg', 'Farooq Mian', 'CC BY 3.0', 'https://creativecommons.org/licenses/by/3.0', 'Himalayan panorama from Sarangkot'),
            ],
            [
                'osm' => ['node', 4213348389],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => "Patale Chhango (Devi's Falls)",
                'local_name' => 'पाताले छाँगो',
                'subcategory' => 'waterfall',
                'wikidata_id' => 'Q37724',
                'geonames_id' => null,
                'ntb_reference' => null,
                'short_description' => 'Subterranean gorge waterfall fed by Phewa Lake’s Pardi Khola stream in southern Pokhara.',
                'description' => 'Known locally as Patale Chhango ("Underworld Waterfall"), the outflow from Phewa Lake plunges into a deep limestone sinkhole tunnel and re-emerges near Gupteshwor Cave.',
                'visitor_notes' => 'Strongest water volume occurs June–October during and just after the monsoon.',
                'address' => 'Chhorepatan, Pokhara-17, Kaski, Nepal',
                'website' => 'https://tourism.pokharamun.gov.np/destinations/3',
                'phone' => '+977-61-524457',
                'estimated_visit_minutes' => 45,
                'duration_source_notes' => 'Allow 45 minutes to tour the fenced gorge walkways and wishing pool.',
                'entrance_fee' => '30.00',
                'fee_source_notes' => 'Pokhara Tourism official destination page lists ticket as NPR 30. https://tourism.pokharamun.gov.np/destinations/3',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Paved walkways with safety fencing; slight slopes and wet spray near viewing rails require care.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'limited',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Pokhara Tourism official destination page lists daily hours 06:00 AM – 06:00 PM. https://tourism.pokharamun.gov.np/destinations/3',
                'weekly_hours' => $this->uniformWeek('06:00', '18:00'),
                'source_name' => 'Pokhara Tourism / Pokhara Metropolitan City',
                'source_url' => 'https://tourism.pokharamun.gov.np/destinations/3',
                'tags' => ['lakes-and-boating' => '1.0000'],
                'aliases' => ['पाताले छाँगो', 'Davis Falls', "Devi's Fall"],
                'media' => $this->commonsMedia('https://upload.wikimedia.org/wikipedia/commons/4/41/Davisefalls.jpg', 'https://commons.wikimedia.org/wiki/File:Davisefalls.jpg', 'Nirmal Dulal', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Patale Chhango (Devi’s Falls) in Pokhara'),
            ],
            [
                'osm' => ['way', 596603713],
                'destination' => 'pokhara-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'World Peace Pagoda (Shanti Stupa)',
                'local_name' => 'विश्व शान्ति स्तुपा',
                'subcategory' => 'stupa',
                'wikidata_id' => 'Q13186128',
                'geonames_id' => null,
                'ntb_reference' => null,
                'short_description' => 'Hilltop white Buddhist peace stupa built by Nipponzan Myohoji overlooking Phewa Lake and Annapurna.',
                'description' => 'Perched atop Anadu hill south of Phewa Lake, one of 80 global Peace Pagodas commands dramatic views over Pokhara Valley, Phewa Lake, and the Annapurna peaks.',
                'visitor_notes' => 'Maintain silence on the white stupa terrace and remove shoes before stepping onto the upper marble platform.',
                'address' => 'Anadu Hill, Pumdi Bhumdi, Pokhara, Nepal',
                'website' => 'https://tourism.pokharamun.gov.np/destinations/4',
                'phone' => '+977-61-524457',
                'estimated_visit_minutes' => 60,
                'duration_source_notes' => 'Allow 60 minutes at the hilltop stupa (allow extra 45–60 min if hiking up from Phewa south shore).',
                'entrance_fee' => '0.00',
                'fee_source_notes' => 'Pokhara Tourism official destination page lists admission as Free. https://tourism.pokharamun.gov.np/destinations/4',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Steep uphill steps from both the southern boat landing trail and the upper parking road preclude step-free wheelchair entry.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'limited',
                'mobility_suitability' => 'no',
                'wheelchair_accessible' => 'no',
                'hours_source_notes' => 'Pokhara Tourism official destination page lists daily hours 06:00 AM – 06:00 PM. https://tourism.pokharamun.gov.np/destinations/4',
                'weekly_hours' => $this->uniformWeek('06:00', '18:00'),
                'source_name' => 'Pokhara Tourism / Pokhara Metropolitan City',
                'source_url' => 'https://tourism.pokharamun.gov.np/destinations/4',
                'tags' => ['spiritual-pilgrimage' => '0.9500', 'mountain-panoramas' => '1.0000'],
                'aliases' => ['विश्व शान्ति स्तुपा', 'Shanti Stupa Pokhara'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c1/Pokhara-Shanti-Stupa.jpg/960px-Pokhara-Shanti-Stupa.jpg', 'https://commons.wikimedia.org/wiki/File:Pokhara-Shanti-Stupa.jpg', 'PageantUpdatess', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'World Peace Pagoda above Phewa Lake'),
            ],
            [
                'osm' => ['way', 102128260],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => 'Begnas Lake',
                'local_name' => 'बेगनास ताल',
                'subcategory' => 'lake',
                'wikidata_id' => 'Q3451677',
                'geonames_id' => 1283645,
                'ntb_reference' => null,
                'short_description' => 'Tranquil freshwater Ramsar-basin lake east of Pokhara ideal for wooden-boat outings and birdwatching.',
                'description' => 'Pokhara’s second-largest lake in Lekhnath offers quieter waters, forested hills, and views toward Annapurna II and Lamjung Himal without city bustle.',
                'visitor_notes' => 'Shoreline access is free 24/7; local wooden boats operate during daytime hours.',
                'address' => 'Begnas, Pokhara-31, Kaski, Nepal',
                'website' => 'https://tourism.pokharamun.gov.np/destinations/5',
                'phone' => '+977-61-524457',
                'estimated_visit_minutes' => 90,
                'duration_source_notes' => 'Allow 90 minutes for dam-side viewpoint, shoreline walk, or calm boating.',
                'entrance_fee' => '0.00',
                'fee_source_notes' => 'Pokhara Tourism official destination page lists Begnas Lake access as Free. https://tourism.pokharamun.gov.np/destinations/5',
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'Level paved lakeside road and embankment terrace allow easy scenic viewing; wooden boats board from stone steps.',
                'child_suitability' => 'yes',
                'elderly_suitability' => 'yes',
                'mobility_suitability' => 'yes',
                'wheelchair_accessible' => 'limited',
                'hours_source_notes' => 'Pokhara Tourism official destination page lists Begnas Lake open 24/7. https://tourism.pokharamun.gov.np/destinations/5',
                'weekly_hours' => $this->allDayWeek(),
                'source_name' => 'Pokhara Tourism / Pokhara Metropolitan City',
                'source_url' => 'https://tourism.pokharamun.gov.np/destinations/5',
                'tags' => ['lakes-and-boating' => '1.0000', 'mountain-panoramas' => '0.7000'],
                'aliases' => ['बेगनास ताल', 'Begnas Tal'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/f/fc/Rishav_Adhikari_Begnastal_4.jpg/960px-Rishav_Adhikari_Begnastal_4.jpg', 'https://commons.wikimedia.org/wiki/File:Rishav_Adhikari_Begnastal_4.jpg', 'Rishav Adhikari', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Begnas Lake in Pokhara Valley'),
            ],
        ];

        foreach ($items as $item) {
            [$osmType, $osmId] = $item['osm'];
            $place = Place::where('osm_type', $osmType)->where('osm_id', $osmId)->first();
            $destination = $destinations[$item['destination']] ?? null;
            $category = $categories[$item['category']] ?? null;
            if (! $place || ! $destination || ! $category) {
                throw new RuntimeException("Missing source place/destination/category for {$item['name']}");
            }

            $attraction = $promoter->promote($place, [
                'destination_id' => $destination->id,
                'category_id' => $category->id,
                'name' => $item['name'],
            ], $admin);

            $curated = [
                'destination_id' => $destination->id,
                'category_id' => $category->id,
                'name' => $item['name'],
                'canonical_name' => $item['name'],
                'local_name' => $item['local_name'],
                'subcategory' => $item['subcategory'],
                'wikidata_id' => $item['wikidata_id'],
                'geonames_id' => $item['geonames_id'],
                'ntb_reference' => $item['ntb_reference'],
                'short_description' => $item['short_description'],
                'description' => $item['description'],
                'visitor_notes' => $item['visitor_notes'],
                'seasonal_notes' => $item['seasonal_notes'] ?? null,
                'address' => $item['address'],
                'website' => $item['website'],
                'phone' => $item['phone'],
                'email' => $item['email'] ?? null,
                'coordinate_source' => $attraction->coordinate_source ?: $place->coordinate_source,
                'coordinate_notes' => sprintf('Verified against OpenStreetMap %s/%d (%s, %s) and official destination coordinates.', $osmType, $osmId, $place->latitude, $place->longitude),
                'coordinates_verified_at' => self::REVIEW_DATE,
                'estimated_visit_minutes' => $item['estimated_visit_minutes'],
                'duration_source_notes' => $item['duration_source_notes'],
                'entrance_fee' => $item['entrance_fee'],
                'fee_currency' => 'NPR',
                'fee_basis' => 'per_person',
                'fee_source_notes' => $item['fee_source_notes'],
                'fee_verified_at' => self::REVIEW_DATE,
                'indoor_outdoor' => $item['indoor_outdoor'],
                'accessibility_notes' => $item['accessibility_notes'],
                'child_suitability' => $item['child_suitability'],
                'elderly_suitability' => $item['elderly_suitability'],
                'mobility_suitability' => $item['mobility_suitability'],
                'wheelchair_accessible' => $item['wheelchair_accessible'],
                'hours_status' => 'reviewed',
                'hours_timezone' => 'Asia/Kathmandu',
                'hours_source_notes' => $item['hours_source_notes'],
                'hours_verified_at' => self::REVIEW_DATE,
                'source_provider' => 'official_authority',
                'source_name' => $item['source_name'],
                'source_url' => $item['source_url'],
                'source_license' => 'ODbL-1.0',
                'verification_status' => 'verified',
                'readiness_status' => 'published',
                'last_verified_at' => self::REVIEW_DATE,
                'last_human_reviewed_at' => Carbon::parse(self::REVIEW_DATE),
                'reviewed_by_user_id' => $admin->id,
                'is_active' => true,
            ];

            $curatedFields = array_values(array_unique(array_merge($attraction->curated_fields ?? [], array_keys($curated), ['tags', 'weekly_hours'])));
            $attraction->forceFill($curated + ['curated_fields' => $curatedFields])->save();

            $syncTags = [];
            foreach ($item['tags'] as $tagSlug => $weight) {
                if (isset($tags[$tagSlug])) {
                    $syncTags[$tags[$tagSlug]->id] = ['weight' => $weight];
                }
            }
            $attraction->tags()->sync($syncTags);

            $attraction->weeklyHours()->delete();
            foreach ($item['weekly_hours'] as $row) {
                $attraction->weeklyHours()->create($row);
            }

            if ($item['media'] !== null) {
                $this->syncMedia($attraction->id, null, $item['media'], $admin);
            }
            $this->syncAliases('attraction', $attraction->id, $attraction->name, $item['aliases'], 'official_authority', $normalizer);
            $precedence->recordCuratedProvenance(
                $attraction,
                ['name', 'latitude', 'longitude', 'description', 'short_description', 'visitor_notes', 'opening_hours', 'entrance_fee', 'fee_currency', 'fee_basis', 'fee_source_notes', 'hours_source_notes', 'website', 'phone', 'wikidata_id', 'geonames_id', 'accessibility_notes', 'weekly_hours'],
                $admin,
                $item['source_name']
            );

            $this->assertReady($attraction->fresh(), $readiness);
        }
    }

    /**
     * Tier-B regional & valley landmarks: verified location, description, and aliases from OSM/Wikidata/NTB;
     * strictly kept in `needs_review` wherever official hours or fees lack direct confirmation (never invented!).
     *
     * @param  array<string, Destination>  $destinations
     * @param  array<string, AttractionCategory>  $categories
     * @param  array<string, InterestTag>  $tags
     */
    private function promoteTierBLandmarks(
        User $admin,
        array $destinations,
        array $categories,
        array $tags,
        SourcePlacePromotionService $promoter,
        SourcePrecedenceService $precedence,
        PlaceNameNormalizer $normalizer
    ): void {
        $landmarks = [
            [
                'osm' => ['node', 11365076870],
                'destination' => 'bhaktapur-np',
                'category' => 'palaces-and-cultural-squares',
                'name' => 'Bhaktapur Durbar Square',
                'local_name' => 'भक्तपुर दरवार क्षेत्र',
                'wikidata_id' => 'Q4900869',
                'ntb_reference' => 'NTB-BKT-DURBAR',
                'short_description' => 'UNESCO World Heritage royal square featuring the 55-Window Palace, Golden Gate, and Vatsala Temple.',
                'description' => 'Medieval Malla palace precinct at the heart of Bhaktapur, renowned for carved Newar woodwork, gilded Sun Dhoka gate, and National Art Museum.',
                'entrance_fee' => '2000.00',
                'fee_currency' => 'NPR',
                'fee_basis' => 'per_person',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'Bhaktapur Municipality adjusted non-SAARC entry fee to NPR 2,000 (USD 15) effective 17 July 2025; SAARC & Chinese NPR 500; Nepali & under 10 free. (NTB legacy table still displays NPR 1,800.) Official counter closing hours require confirmation.',
                'website' => 'https://www.bhaktapurmun.gov.np/',
                'phone' => '+977-01-6612249',
                'visitor_notes' => 'Old city streets remain walkable at all hours; municipal ticket booths collect entrance fees at city entry points during daytime.',
                'tags' => ['cultural-heritage' => '1.0000', 'architecture-woodcraft' => '1.0000'],
                'aliases' => ['भक्तपुर दरवार क्षेत्र', 'Bhaktapur Layaku'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c9/View_of_Bhaktapur_Durbar_Square.jpg/960px-View_of_Bhaktapur_Durbar_Square.jpg', 'https://commons.wikimedia.org/wiki/File:View_of_Bhaktapur_Durbar_Square.jpg', 'Bikram Pratap Singh', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Bhaktapur Durbar Square'),
            ],
            [
                'osm' => ['way', 85470341],
                'destination' => 'bhaktapur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Nyatapola Temple',
                'local_name' => 'न्यातपोल मन्दिर',
                'wikidata_id' => 'Q1513892',
                'short_description' => 'Five-story pagoda temple built in 1702 CE by King Bhupatindra Malla on Taumadhi Square.',
                'description' => 'Tallest traditional pagoda monument in Nepal rising across five stepped brick plinths guarded by paired stone guardians in Bhaktapur.',
                'visitor_notes' => 'Located inside Bhaktapur’s ticketed heritage zone; steep five-tier stone plinth steps.',
                'tags' => ['architecture-woodcraft' => '1.0000', 'cultural-heritage' => '0.9500', 'spiritual-pilgrimage' => '0.7000'],
                'aliases' => ['न्यातपोल मन्दिर', 'Five-Story Temple Bhaktapur'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/6/6c/Nyatapol_by_GP15.JPG/960px-Nyatapol_by_GP15.JPG', 'https://commons.wikimedia.org/wiki/File:Nyatapol_by_GP15.JPG', 'Ganesh Paudel', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Nyatapola Temple in Taumadhi Square, Bhaktapur'),
            ],
            [
                'osm' => ['way', 186264410],
                'destination' => 'bhaktapur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Changu Narayan Temple',
                'local_name' => 'चाँगुनारायण मन्दिर',
                'wikidata_id' => 'Q1062150',
                'ntb_reference' => 'NTB-BKT-CHANGU',
                'short_description' => 'UNESCO-listed hilltop Vaishnav shrine holding Nepal’s oldest known stone inscription (464 CE).',
                'description' => 'Set on a ridge north of Bhaktapur, Changu Narayan preserves Licchavi stone sculptures, King Manadeva’s 5th-century pillar inscription, and carved Newar struts.',
                'entrance_fee' => '300.00',
                'fee_currency' => 'NPR',
                'fee_basis' => 'per_person',
                'nepali_entrance_fee' => '0.00',
                'fee_source_notes' => 'NTB heritage fee table: NPR 300 foreign/Chinese nationals, NPR 100 SAARC, Nepali free. Official opening hours remain unconfirmed on municipal website.',
                'phone' => '+977-01-5090958',
                'tags' => ['cultural-heritage' => '1.0000', 'spiritual-pilgrimage' => '0.9000', 'architecture-woodcraft' => '0.8500'],
                'aliases' => ['चाँगुनारायण मन्दिर', 'Changunarayan'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/9/99/Changu_Narayan-Garuda_Narayana-10-ost-2013-gje.jpg/960px-Changu_Narayan-Garuda_Narayana-10-ost-2013-gje.jpg', 'https://commons.wikimedia.org/wiki/File:Changu_Narayan-Garuda_Narayana-10-ost-2013-gje.jpg', 'Gerd Eichmann', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Changu Narayan Temple courtyard sculpture'),
            ],
            [
                'osm' => ['way', 185746728],
                'destination' => 'bhaktapur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Bhairavnath Temple',
                'local_name' => 'भैरवनाथ मन्दिर',
                'wikidata_id' => 'Q854699',
                'short_description' => 'Three-roofed rectangular pagoda temple facing Taumadhi Square beside Nyatapola.',
                'description' => 'Dedicated to Lord Bhairav and central to Bhaktapur’s Bisket Jatra chariot festival each Nepali New Year.',
                'tags' => ['architecture-woodcraft' => '0.9000', 'spiritual-pilgrimage' => '0.8500'],
                'aliases' => ['भैरवनाथ मन्दिर', 'Bhairabnath Temple'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c6/Bhaktapur-Bhairava_Mandir_am_Taumadhi_Tole-02-2007-gje.jpg/960px-Bhaktapur-Bhairava_Mandir_am_Taumadhi_Tole-02-2007-gje.jpg', 'https://commons.wikimedia.org/wiki/File:Bhaktapur-Bhairava_Mandir_am_Taumadhi_Tole-02-2007-gje.jpg', 'Gerd Eichmann', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Bhairavnath Temple in Bhaktapur'),
            ],
            [
                'osm' => ['way', 85552443],
                'destination' => 'kathmandu-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Budhanilkantha Temple',
                'local_name' => 'बूढानीलकण्ठ मन्दिर',
                'wikidata_id' => 'Q1001415',
                'short_description' => 'Open-air shrine of the 5-metre reclining black-basalt Vishnu resting on a cosmic serpent pond.',
                'description' => 'Located below Shivapuri hill north of Kathmandu, housing a monolithic 7th-century Licchavi stone carving of Lord Narayana floating in a sacred tank.',
                'visitor_notes' => 'Non-Hindus may view the stone image from the courtyard perimeter; courtyard photography/hours depend on temple trust rules.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.8500'],
                'aliases' => ['बूढानीलकण्ठ मन्दिर', 'Sleeping Vishnu'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/e/e7/Budhanilkantha_Temple_Entrance.jpg/960px-Budhanilkantha_Temple_Entrance.jpg', 'https://commons.wikimedia.org/wiki/File:Budhanilkantha_Temple_Entrance.jpg', 'Bharatahs', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Budhanilkantha Temple precinct'),
            ],
            [
                'osm' => ['way', 208812198],
                'destination' => 'kathmandu-np',
                'category' => 'museums',
                'name' => 'Natural History Museum of Nepal',
                'local_name' => 'प्राकृतिक विज्ञान सङ्ग्रहालय',
                'wikidata_id' => 'Q6980524',
                'short_description' => 'Tribhuvan University museum at the foot of Swayambhu exhibiting Himalayan flora, fauna, and fossils.',
                'description' => 'Founded in 1975 at Swayambhu, preserving over 50,000 specimens of Nepalese insects, butterflies, birds, mammals, and fossils.',
                'tags' => ['history-and-museums' => '0.9500', 'wildlife-and-safari' => '0.8000'],
                'aliases' => ['प्राकृतिक विज्ञान सङ्ग्रहालय', 'National History Museum Swayambhu'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/7/7d/Natural_History_Museum_Nepal_-_2.jpg/960px-Natural_History_Museum_Nepal_-_2.jpg', 'https://commons.wikimedia.org/wiki/File:Natural_History_Museum_Nepal_-_2.jpg', 'Ganesh Paudel', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Natural History Museum of Nepal at Swayambhu'),
            ],
            [
                'osm' => ['way', 183558418],
                'destination' => 'kathmandu-np',
                'category' => 'heritage-and-monuments',
                'name' => 'Kasthamandap',
                'local_name' => 'काष्ठमण्डप',
                'wikidata_id' => 'Q6374805',
                'short_description' => 'Historic timber pavilion at Maru Tole that gave Kathmandu its name, reconstructed using traditional joinery.',
                'description' => 'Three-story timber rest-house pavilion originally built in the early medieval period near Basantapur Durbar Square.',
                'tags' => ['architecture-woodcraft' => '1.0000', 'cultural-heritage' => '0.9000'],
                'aliases' => ['काष्ठमण्डप', 'Maru Sattal'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/15/Kasthamandap_Kathmandu_%282023%29.jpg/960px-Kasthamandap_Kathmandu_%282023%29.jpg', 'https://commons.wikimedia.org/wiki/File:Kasthamandap_Kathmandu_(2023).jpg', 'Chainwit.', 'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0', 'Reconstructed Kasthamandap in Kathmandu'),
            ],
            [
                'osm' => ['way', 28523872],
                'destination' => 'kathmandu-np',
                'category' => 'parks-and-gardens',
                'name' => 'Ratna Park',
                'local_name' => 'रत्न पार्क',
                'wikidata_id' => 'Q7295836',
                'short_description' => 'Central municipal park near Rani Pokhari and Tundikhel in downtown Kathmandu.',
                'description' => 'Public green urban park beside Rani Pokhari operated by Kathmandu Metropolitan City.',
                'tags' => ['garden-design' => '0.8000'],
                'aliases' => ['रत्न पार्क', 'Shankhadhar Park'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/3/30/Transport_Kathmandu_2013.JPG/960px-Transport_Kathmandu_2013.JPG', 'https://commons.wikimedia.org/wiki/File:Transport_Kathmandu_2013.JPG', 'Bluyten', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Central Kathmandu around Ratna Park'),
            ],
            [
                'osm' => ['way', 136525992],
                'destination' => 'kathmandu-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Sankata Temple',
                'local_name' => 'संकटा मन्दिर',
                'wikidata_id' => 'Q24906513',
                'short_description' => 'Historic Tebahal courtyard shrine revered by both Hindu and Newar Buddhist devotees.',
                'description' => 'Located south of New Road in Tebahal, Sankata Temple sees large Saturday devotion and classic Newar courtyard architecture.',
                'tags' => ['spiritual-pilgrimage' => '0.9500', 'cultural-heritage' => '0.7000'],
                'aliases' => ['संकटा मन्दिर', 'Tebahal Sankata'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/a/a6/Sankata_Temple_Tebahal_Kathmandu_Nepal_Rajesh_Dhungana_%288%29.jpg/960px-Sankata_Temple_Tebahal_Kathmandu_Nepal_Rajesh_Dhungana_%288%29.jpg', 'https://commons.wikimedia.org/wiki/File:Sankata_Temple_Tebahal_Kathmandu_Nepal_Rajesh_Dhungana_(8).jpg', 'Rajesh Dhungana', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Sankata Temple at Tebahal, Kathmandu'),
            ],
            [
                'osm' => ['relation', 4624856],
                'destination' => 'lalitpur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Hiranya Varna Mahavihar (Golden Temple)',
                'local_name' => 'हिरण्यवर्ण महाविहार',
                'wikidata_id' => 'Q5769439',
                'short_description' => '12th-century gilt-copper Newar Buddhist monastery (Kwa Bahal) north of Patan Durbar Square.',
                'description' => 'Famous three-roofed gilded bronze facade courtyard monastery in Patan with intricate metal reliefs, prayer wheels, and historic manuscripts.',
                'visitor_notes' => 'Remove leather items (belts/shoes) before entering the sacred inner courtyard; modest modest gate fee charged locally needs confirmation.',
                'tags' => ['architecture-woodcraft' => '1.0000', 'spiritual-pilgrimage' => '0.9500', 'cultural-heritage' => '0.9000'],
                'aliases' => ['हिरण्यवर्ण महाविहार', 'Kwa Bahal', 'Golden Temple Patan'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/c0/2015-03-30_04-15_Nepal_926_Patan%2C_Lalitpur%2C_Golden_Temple_%2816769604853%29.jpg/960px-2015-03-30_04-15_Nepal_926_Patan%2C_Lalitpur%2C_Golden_Temple_%2816769604853%29.jpg', 'https://commons.wikimedia.org/wiki/File:2015-03-30_04-15_Nepal_926_Patan,_Lalitpur,_Golden_Temple_(16769604853).jpg', 'Allie_Caulfield', 'CC BY 2.0', 'https://creativecommons.org/licenses/by/2.0', 'Golden Temple courtyard in Lalitpur'),
            ],
            [
                'osm' => ['way', 44843317],
                'destination' => 'pokhara-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Tal Barahi Temple',
                'local_name' => 'तालबाराही मन्दिर',
                'wikidata_id' => 'Q16172918',
                'short_description' => 'Two-story pagoda shrine on a small island in the middle of Phewa Lake.',
                'description' => 'Dedicated to Goddess Ajima (Barahi), reached by short wooden rowboat ride from Pokhara’s Barahi Ghat.',
                'visitor_notes' => 'Temple entry is free; wooden boat fare from Barahi Ghat is set by the local boat committee.',
                'tags' => ['spiritual-pilgrimage' => '0.9000', 'lakes-and-boating' => '0.9500'],
                'aliases' => ['तालबाराही मन्दिर', 'Taal Barahi Mandir'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/13/Taal_Barahi_Temple_-_Pokhara_-_02.jpg/960px-Taal_Barahi_Temple_-_Pokhara_-_02.jpg', 'https://commons.wikimedia.org/wiki/File:Taal_Barahi_Temple_-_Pokhara_-_02.jpg', 'Maesi64', 'CC0', 'http://creativecommons.org/publicdomain/zero/1.0/deed.en', 'Tal Barahi island shrine on Phewa Lake'),
            ],
            [
                'osm' => ['way', 240403010],
                'destination' => 'pokhara-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Bindhyabasini Temple',
                'local_name' => 'विन्ध्यवासिनी मन्दिर',
                'wikidata_id' => 'Q16254765',
                'short_description' => 'Historic hilltop Hindu temple above Pokhara’s Old Bazaar.',
                'description' => 'One of Pokhara’s oldest religious shrines dedicated to Goddess Bindhyabasini, offering panoramic views over the old town and Annapurna range.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'mountain-panoramas' => '0.6000'],
                'aliases' => ['विन्ध्यवासिनी मन्दिर'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/0/0c/Bindhyabasini_Temple_GP_%283%29.JPG/960px-Bindhyabasini_Temple_GP_%283%29.JPG', 'https://commons.wikimedia.org/wiki/File:Bindhyabasini_Temple_GP_(3).JPG', 'Ganesh Paudel', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Bindhyabasini Temple in Pokhara'),
            ],
            [
                'osm' => ['way', 454210722],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => 'Mahendra Cave',
                'local_name' => 'महेन्द्र गुफा',
                'short_description' => 'Large limestone karst cavern in northern Pokhara (Batulechaur).',
                'description' => 'Popular natural limestone cave system with stalactites, stalagmites, and an inner Shiva shrine.',
                'tags' => ['lakes-and-boating' => '0.9000'],
                'aliases' => ['महेन्द्र गुफा', 'Mahendra Gupha'],
            ],
            [
                'osm' => ['node', 3678974492],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => 'Bat Cave (Chamero Gupha)',
                'local_name' => 'चमेरो गुफा',
                'wikidata_id' => 'Q31209926',
                'short_description' => 'Limestone cave near Mahendra Cave sheltering horseshoe bats along a 150 m underground passage.',
                'description' => 'Natural karst cave in Batulechaur known for roosting bats and narrow rocky exit passages requiring care and torchlight.',
                'tags' => ['lakes-and-boating' => '0.9000', 'wildlife-and-safari' => '0.6000'],
                'aliases' => ['चमेरो गुफा', 'Chamero Gupha'],
            ],
            [
                'osm' => ['node', 4059523410],
                'destination' => 'pokhara-np',
                'category' => 'lakes-and-natural-sites',
                'name' => 'Gupteshwor Mahadev Cave',
                'local_name' => 'गुप्तेश्वर महादेव गुफा',
                'short_description' => 'Sacred limestone cave directly across from Devi’s Falls housing an underground Shiva shrine.',
                'description' => 'Spiral staircase descends into caverns carved by the subterranean outlet of Devi’s Falls.',
                'tags' => ['lakes-and-boating' => '0.9000', 'spiritual-pilgrimage' => '0.8000'],
                'aliases' => ['गुप्तेश्वर महादेव गुफा', 'Gupteshwar Cave'],
            ],
            [
                'osm' => ['node', 3388349822],
                'destination' => 'dhulikhel-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Thrangu Tashi Yangtse Monastery (Namo Buddha)',
                'local_name' => 'नमोबुद्ध गुम्बा',
                'wikidata_id' => 'Q7797125',
                'short_description' => 'Sacred hilltop Buddhist pilgrimage monastery above Dhulikhel and Panauti.',
                'description' => 'Major Tibetan Buddhist monastic complex at Namo Buddha marking the sacred Jataka site of Prince Mahasattva, with wide eastern Himalayan views.',
                'website' => 'https://namobuddha.org/',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'himalayan-culture' => '0.9000', 'mountain-panoramas' => '0.8500'],
                'aliases' => ['नमोबुद्ध', 'Namo Buddha Monastery'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/2/27/Thrangu_Tashi_Yangtse_Monastery.jpg/960px-Thrangu_Tashi_Yangtse_Monastery.jpg', 'https://commons.wikimedia.org/wiki/File:Thrangu_Tashi_Yangtse_Monastery.jpg', 'Brian Dell', 'Public domain', null, 'Thrangu Tashi Yangtse Monastery at Namo Buddha'),
            ],
            [
                'osm' => ['way', 166902141],
                'destination' => 'dhulikhel-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Chandeshwori Temple',
                'local_name' => 'चण्डेश्वरी मन्दिर',
                'wikidata_id' => 'Q5071024',
                'short_description' => '17th-century three-tiered pagoda shrine in forested Punyamata valley near Banepa and Dhulikhel.',
                'description' => 'Historic Newar temple famous for vivid wall murals of Bhairav and Durga along a quiet riverside path.',
                'tags' => ['spiritual-pilgrimage' => '0.9000', 'architecture-woodcraft' => '0.8500'],
                'aliases' => ['चण्डेश्वरी मन्दिर', 'Chandeshwari Temple'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/c/cb/Chandeshwari_Temple.JPG/960px-Chandeshwari_Temple.JPG', 'https://commons.wikimedia.org/wiki/File:Chandeshwari_Temple.JPG', 'Brian Dell', 'Public domain', null, 'Chandeshwori Temple near Banepa and Dhulikhel'),
            ],
            [
                'osm' => ['node', 567142203],
                'destination' => 'bharatpur-np',
                'category' => 'museums',
                'name' => 'Tharu Cultural Museum & Research Center',
                'local_name' => 'थारु सांस्कृतिक संग्रहालय',
                'ntb_reference' => 'NTB-CHITWAN-THARU',
                'short_description' => 'Indigenous Tharu heritage museum in Bachhauli near Sauraha, Chitwan.',
                'description' => 'Community museum preserving traditional Tharu agricultural tools, mud-wall murals, costumes, and domestic architecture.',
                'entrance_fee' => '25.00',
                'fee_currency' => 'NPR',
                'fee_basis' => 'per_person',
                'nepali_entrance_fee' => '10.00',
                'fee_source_notes' => 'NTB heritage table lists NPR 25 foreign/Chinese, NPR 15 SAARC, NPR 10 Nepali (under 10 free); note several 2025/2026 visitor guides quote NPR 150 at the gate. Kept in needs_review until operator confirms current counter rate and hours.',
                'tags' => ['history-and-museums' => '1.0000', 'cultural-heritage' => '0.8500'],
                'aliases' => ['थारु सांस्कृतिक संग्रहालय', 'Tharu Cultural Museum Bachhauli'],
            ],
            [
                'osm' => ['node', 9798944138],
                'destination' => 'bharatpur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Devghat Dham',
                'local_name' => 'देवघाट धाम',
                'short_description' => 'Sacred Hindu river confluence where the Trishuli and Kali Gandaki meet north of Bharatpur.',
                'description' => 'Major pilgrimage site and riverside suspension-bridge complex set in forested hills along the Narayani headwaters.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'lakes-and-boating' => '0.5000'],
                'aliases' => ['देवघाट धाम', 'Devghat'],
            ],
            [
                'osm' => ['node', 3595105449],
                'destination' => 'janakpur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Janaki Mandir',
                'local_name' => 'जानकी मन्दिर',
                'wikidata_id' => 'Q3161830',
                'geonames_id' => 7943853,
                'short_description' => 'Grand 1910 marble-and-dome Mithila–Mughal temple dedicated to Goddess Sita in Janakpurdham.',
                'description' => 'Iconic white three-story temple complex with 60 rooms and ornate domes at the centre of Mithila pilgrimage.',
                'visitor_notes' => 'Main temple courtyard has no entry fee; adjacent Vivah Mandap or museum wings may charge separate modest tickets when open.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.9500', 'architecture-woodcraft' => '0.8500'],
                'aliases' => ['जानकी मन्दिर', 'Nau Lakha Mandir'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/f/fa/Janki_Mandir_of_Janakpur_Dham%28Nepal%29.jpg/960px-Janki_Mandir_of_Janakpur_Dham%28Nepal%29.jpg', 'https://commons.wikimedia.org/wiki/File:Janki_Mandir_of_Janakpur_Dham(Nepal).jpg', 'Adutta.np', 'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0', 'Janaki Mandir in Janakpurdham'),
            ],
            [
                'osm' => ['way', 415014511],
                'destination' => 'janakpur-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Ram Sita Vivah Mandap',
                'local_name' => 'विवाह मण्डप',
                'short_description' => 'Pavilion garden beside Janaki Mandir commemorating the marriage of Rama and Sita.',
                'description' => 'Garden pavilion courtyard adjacent to Janaki Mandir featuring pagoda roofs and diorama shrines.',
                'tags' => ['spiritual-pilgrimage' => '0.9500', 'cultural-heritage' => '0.8000'],
                'aliases' => ['विवाह मण्डप', 'Bibah Mandapa'],
            ],
            [
                'osm' => ['node', 9796128091],
                'destination' => 'dharan-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Budha Subba Kirant Temple',
                'local_name' => 'बुढासुब्बा मन्दिर',
                'short_description' => 'Forested hilltop shrine in Bijayapur, Dharan, revered in Kirat and Hindu traditions.',
                'description' => 'Set amid distinctive tip-less bamboo groves in Bijayapur above Dharan.',
                'tags' => ['spiritual-pilgrimage' => '0.9500', 'cultural-heritage' => '0.8500'],
                'aliases' => ['बुढासुब्बा मन्दिर', 'Budha Subba Temple'],
            ],
            [
                'osm' => ['node', 3431031254],
                'destination' => 'dharan-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Dantakali Temple',
                'local_name' => 'दन्तकाली मन्दिर',
                'short_description' => 'Hilltop Shakti Peetha shrine in Bijayapur overlooking Dharan town.',
                'description' => 'Ancient hilltop temple accessible via stone steps above Dharan Bazaar.',
                'tags' => ['spiritual-pilgrimage' => '0.9500', 'mountain-panoramas' => '0.5000'],
                'aliases' => ['दन्तकाली मन्दिर'],
            ],
            [
                'osm' => ['way', 990108743],
                'destination' => 'biratnagar-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Birateshwor Mandir',
                'local_name' => 'विराटेश्वर मन्दिर',
                'short_description' => 'Major historic Shiva temple in central Biratnagar.',
                'description' => 'Prominent regional temple in Morang’s provincial capital.',
                'tags' => ['spiritual-pilgrimage' => '0.9000'],
                'aliases' => ['विराटेश्वर मन्दिर'],
            ],
            [
                'osm' => ['node', 2029905265],
                'destination' => 'biratnagar-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Baba Garibnath Shiv Mandir',
                'local_name' => 'बाबा गरिबनाथ शिव मन्दिर',
                'short_description' => 'Well-known Shiva shrine in downtown Biratnagar.',
                'description' => 'Central Biratnagar temple visited regularly during Mahashivaratri and Shrawan.',
                'tags' => ['spiritual-pilgrimage' => '0.9000'],
                'aliases' => ['बाबा गरिबनाथ शिव मन्दिर'],
            ],
            [
                'osm' => ['relation', 4815272],
                'destination' => 'hetauda-np',
                'category' => 'wildlife-and-conservation',
                'name' => 'Parsa National Park',
                'local_name' => 'पर्सा राष्ट्रिय निकुञ्‍ज',
                'wikidata_id' => 'Q4351857',
                'short_description' => 'Protected sal-forest and Terai wildlife park south of Hetauda adjoining Chitwan National Park.',
                'description' => 'Covers Churia foothills and subtropical plains supporting wild Asian elephants, tigers, gaurs, and diverse birdlife.',
                'website' => 'https://parsanationalpark.gov.np/',
                'tags' => ['wildlife-and-safari' => '1.0000'],
                'aliases' => ['पर्सा राष्ट्रिय निकुञ्ज'],
            ],
            [
                'osm' => ['way', 837564073],
                'destination' => 'hetauda-np',
                'category' => 'parks-and-gardens',
                'name' => 'Pushpa Lal Park',
                'local_name' => 'पुष्पलाल पार्क',
                'short_description' => 'Central municipal park in Hetauda city.',
                'description' => 'Urban public park and recreational green space in downtown Hetauda.',
                'tags' => ['garden-design' => '0.8000'],
                'aliases' => ['पुष्पलाल पार्क'],
            ],
            [
                'osm' => ['node', 1323518139],
                'destination' => 'nepalgunj-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Bageshwori Temple',
                'local_name' => 'बागेश्वरी मन्दिर',
                'wikidata_id' => 'Q13183892',
                'short_description' => 'Famous western-Nepal Shakti shrine with a pond-side Mustache-Shiva (Junge Mahadev) temple in Nepalgunj.',
                'description' => 'Major Hindu pilgrimage site of Lumbini Province’s western Terai beside a walled temple tank.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.8000'],
                'aliases' => ['बागेश्वरी मन्दिर', 'Bageswari Temple'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/e/e9/Nepalgunj_skyline.jpg/960px-Nepalgunj_skyline.jpg', 'https://commons.wikimedia.org/wiki/File:Nepalgunj_skyline.jpg', 'Rabin Karki', 'CC BY 3.0', 'https://creativecommons.org/licenses/by/3.0', 'Nepalgunj city'),
            ],
            [
                'osm' => ['node', 3121911983],
                'destination' => 'dhangadhi-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Shri Nainadevi Bhagwati Mandir',
                'local_name' => 'श्री नैनादेवी भगवती मन्दिर',
                'short_description' => 'Prominent hillside-style courtyard Bhagwati temple in central Dhangadhi.',
                'description' => 'Popular religious shrine in Kailali District; OSM contributor tags list 05:00–21:00 daily pending official trust verification.',
                'tags' => ['spiritual-pilgrimage' => '0.9500'],
                'aliases' => ['नैनादेवी मन्दिर Dhangadhi'],
            ],
            [
                'osm' => ['node', 3359338503],
                'destination' => 'tansen-np',
                'category' => 'palaces-and-cultural-squares',
                'name' => 'Rani Mahal (Ranighat Palace)',
                'local_name' => 'रानीमहल',
                'wikidata_id' => 'Q13185406',
                'short_description' => '1897 neo-classical Rana palace perched on a rock cliff over the Kali Gandaki river north of Tansen.',
                'description' => 'Built by General Khadga Shamsher Jung Bahadur Rana in memory of his queen Tej Kumari, often called the "Taj Mahal of Nepal".',
                'tags' => ['cultural-heritage' => '1.0000', 'architecture-woodcraft' => '0.9000', 'history-and-museums' => '0.8000'],
                'aliases' => ['रानीमहल', 'Rani Ghat Palace'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/8/85/RaniMahal%2C_Palpa.jpg/960px-RaniMahal%2C_Palpa.jpg', 'https://commons.wikimedia.org/wiki/File:RaniMahal,_Palpa.jpg', 'DrooNa.Bhusal', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Rani Mahal overlooking the Kali Gandaki river'),
            ],
            [
                'osm' => ['way', 239160142],
                'destination' => 'tansen-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Amar Narayan Temple',
                'local_name' => 'अमर नारायण मन्दिर',
                'wikidata_id' => 'Q109321229',
                'short_description' => 'Early 19th-century three-tiered Newar-style pagoda shrine in Tansen built by Amar Singh Thapa.',
                'description' => 'Built in 1807 CE surrounded by brick-walled gardens and historic stone water spouts.',
                'tags' => ['architecture-woodcraft' => '0.9500', 'spiritual-pilgrimage' => '0.8500'],
                'aliases' => ['अमर नारायण मन्दिर'],
            ],
            [
                'osm' => ['node', 3123595025],
                'destination' => 'besisahar-np',
                'category' => 'museums',
                'name' => 'Tamu Sangrahalaya (Gurung Museum)',
                'local_name' => 'तमु संग्रहालय',
                'short_description' => 'Ethnographic museum in Besisahar showcasing Gurung (Tamu) cultural attire and mountain heritage.',
                'description' => 'Community museum in Lamjung highlighting traditional Tamu household objects, textiles, and mountain traditions.',
                'tags' => ['history-and-museums' => '0.9500', 'himalayan-culture' => '0.9000'],
                'aliases' => ['तमु संग्रहालय', 'Tamu Sangrahalaya'],
            ],
            [
                'osm' => ['way', 488277126],
                'destination' => 'besisahar-np',
                'category' => 'heritage-and-monuments',
                'name' => 'Lamjung Durbar Area',
                'local_name' => 'लमजुङ दरवार क्षेत्र',
                'short_description' => 'Hilltop historic fortress complex at Gaunshahar above Besisahar.',
                'description' => '16th-century seat of the Shah dynasty ancestors overlooking the Marshyangdi valley and Manaslu peaks.',
                'tags' => ['cultural-heritage' => '0.9000', 'mountain-panoramas' => '0.8500'],
                'aliases' => ['लमजुङ दरवार', 'Gaunshahar Durbar'],
            ],
            [
                'osm' => ['node', 5300595245],
                'destination' => 'beni-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Galeshwar Mandir',
                'local_name' => 'गलेश्वर मन्दिर',
                'short_description' => 'Sacred Hindu shrine along the Kali Gandaki river north of Beni featuring a massive natural rock chakra.',
                'description' => 'Ancient Shiva pilgrimage centre on a solid stone slab beside the Kali Gandaki on the route to Muktinath.',
                'tags' => ['spiritual-pilgrimage' => '1.0000'],
                'aliases' => ['गलेश्वर मन्दिर', 'Galeshwor Dham'],
            ],
            [
                'osm' => ['node', 3522899527],
                'destination' => 'baglung-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Baglung Kalika Bhagawati Temple',
                'local_name' => 'बागलुङ कालिका मन्दिर',
                'short_description' => 'Forested river-bluff temple dedicated to Goddess Kalika at the gateway of Baglung.',
                'description' => 'Revered 16th-century Dhaulagiri-region shrine above the Kali Gandaki confluence.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'cultural-heritage' => '0.8000'],
                'aliases' => ['बागलुङ कालिका मन्दिर', 'Kalika Temple Baglung'],
            ],
            [
                'osm' => ['way', 83590306],
                'destination' => 'lo-manthang-np',
                'category' => 'palaces-and-cultural-squares',
                'name' => 'Royal Palace of Lo Manthang',
                'local_name' => 'लोमान्थाङ दरवार',
                'short_description' => '15th-century five-story whitewashed mud-brick palace at the centre of the walled city of Lo Manthang.',
                'description' => 'Historic seat of the Kingdom of Lo (Mustang) inside Upper Mustang’s earthen city walls.',
                'visitor_notes' => 'Upper Mustang restricted-area permit required for foreign visitors.',
                'tags' => ['himalayan-culture' => '1.0000', 'cultural-heritage' => '0.9500'],
                'aliases' => ['लोमान्थाङ दरवार', 'Mustang Royal Palace'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/1/1a/The_Walled_City_of_Lo_Manthang.jpg/960px-The_Walled_City_of_Lo_Manthang.jpg', 'https://commons.wikimedia.org/wiki/File:The_Walled_City_of_Lo_Manthang.jpg', 'Megaurab09', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Walled city of Lo Manthang'),
            ],
            [
                'osm' => ['way', 675891044],
                'destination' => 'lo-manthang-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Choede Monastery',
                'local_name' => 'छोदे गुम्बा',
                'short_description' => 'Historic Sakya Buddhist monastery inside Lo Manthang known for sacred masks and monastic murals.',
                'description' => 'Active Sakya monastery complex within the walls of Lo Manthang hosting the annual Tiji festival.',
                'tags' => ['himalayan-culture' => '1.0000', 'spiritual-pilgrimage' => '0.9500'],
                'aliases' => ['छोदे गुम्बा', 'Chode Gompa'],
            ],
            [
                'osm' => ['node', 973481981],
                'destination' => 'lo-manthang-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Namgyal Gompa',
                'local_name' => 'नाम्ग्याल गुम्बा',
                'short_description' => 'Hilltop monastery overlooking the Lo Manthang valley in Upper Mustang.',
                'description' => 'Historic hilltop gompa north-west of Lo Manthang walls serving local settlements.',
                'tags' => ['himalayan-culture' => '0.9500', 'spiritual-pilgrimage' => '0.9000', 'mountain-panoramas' => '0.7500'],
                'aliases' => ['नाम्ग्याल गुम्बा'],
            ],
            [
                'osm' => ['node', 297420323],
                'destination' => 'jomsom-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Kagbeni Gompa (Kag Chode Thupten Samphel Ling)',
                'local_name' => 'कागबेनी गुम्बा',
                'short_description' => 'Red mud-brick Sakya monastery above the Kali Gandaki–Kag Khola confluence in Mustang.',
                'description' => '15th-century Tibetan Buddhist monastery guarding the historic gateway between Lower and Upper Mustang.',
                'tags' => ['himalayan-culture' => '1.0000', 'spiritual-pilgrimage' => '0.9000'],
                'aliases' => ['कागबेनी गुम्बा', 'Kagbeni Monastery'],
            ],
            [
                'osm' => ['node', 5169240540],
                'destination' => 'jomsom-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Muktinath Temple & Sacred Flame Shrine',
                'local_name' => 'मुक्तिनाथ मन्दिर',
                'wikidata_id' => 'Q1025465',
                'geonames_id' => 7800944,
                'short_description' => 'High-altitude Hindu and Buddhist pilgrimage temple at 3,800 m in Mustang with 108 bull-headed water spouts.',
                'description' => 'Revered as Mukti Kshetra by Hindus and Chumig Gyatsa by Tibetan Buddhists, featuring the eternal Jwala Mai natural gas flame.',
                'visitor_notes' => 'Situated at ~3,710–3,800 m elevation; allow time for altitude acclimatization when ascending from Jomsom.',
                'tags' => ['spiritual-pilgrimage' => '1.0000', 'himalayan-culture' => '1.0000', 'mountain-panoramas' => '0.8500'],
                'aliases' => ['मुक्तिनाथ मन्दिर', 'Chumig Gyatsa', 'Jwala Mai'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/f/fa/Muktinath_Temple_%281%29.jpg/960px-Muktinath_Temple_%281%29.jpg', 'https://commons.wikimedia.org/wiki/File:Muktinath_Temple_(1).jpg', 'Faj2323', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Muktinath Temple in Mustang'),
            ],
            [
                'osm' => ['node', 6430291886],
                'destination' => 'jomsom-np',
                'category' => 'museums',
                'name' => 'Thakali Cultural Museum (Marpha / Jomsom)',
                'local_name' => 'थकाली सांस्कृतिक संग्रहालय',
                'short_description' => 'Local museum documenting traditional Thakali homes, caravan trade, and Mustang highland life.',
                'description' => 'Preserves historic Kali Gandaki valley trade artifacts, kitchenware, and Thakali community customs.',
                'tags' => ['himalayan-culture' => '0.9500', 'history-and-museums' => '0.9000'],
                'aliases' => ['थकाली सांस्कृतिक संग्रहालय'],
            ],
            [
                'osm' => ['relation', 4497739],
                'destination' => 'jomsom-np',
                'category' => 'wildlife-and-conservation',
                'name' => 'Annapurna Conservation Area',
                'local_name' => 'अन्‍नपूर्ण संरक्षण क्षेत्र',
                'wikidata_id' => 'Q2982581',
                'short_description' => 'Nepal’s largest protected conservation area spanning 7,629 sq km across the Annapurna and Mustang Himalayas.',
                'description' => 'Managed by NTNC, protecting ecosystems from subtropical oak valleys to trans-Himalayan Mustang plateaus. ACAP entry permits apply for trekking visitors.',
                'tags' => ['wildlife-and-safari' => '1.0000', 'mountain-panoramas' => '1.0000', 'himalayan-culture' => '0.8500'],
                'aliases' => ['अन्नपूर्ण संरक्षण क्षेत्र', 'ACAP'],
                'media' => $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/0/06/Pokhara%2C_Annapurna_Himal%2C_Machhapuchchhre%2C_Nepal.jpg/960px-Pokhara%2C_Annapurna_Himal%2C_Machhapuchchhre%2C_Nepal.jpg', 'https://commons.wikimedia.org/wiki/File:Pokhara,_Annapurna_Himal,_Machhapuchchhre,_Nepal.jpg', 'Vyacheslav Argenberg', 'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0', 'Annapurna Himalaya conservation landscape'),
            ],
            [
                'osm' => ['node', 9771016113],
                'destination' => 'damak-np',
                'category' => 'temples-and-religious-sites',
                'name' => 'Nilkanteshwar Shiv Panchayan Temple',
                'local_name' => 'नीलकण्ठेश्वर शिव पञ्चायन मन्दिर',
                'short_description' => 'Local Panchayan Shiva temple serving Damak area in Jhapa.',
                'description' => 'Community Hindu temple complex in Damak area.',
                'tags' => ['spiritual-pilgrimage' => '0.8500'],
                'aliases' => ['नीलकण्ठेश्वर शिव पञ्चायन मन्दिर'],
            ],
            [
                'osm' => ['node', 575545988],
                'destination' => 'birtamod-np',
                'category' => 'heritage-and-monuments',
                'name' => 'Mukti Chowk',
                'local_name' => 'मुक्ति चोक',
                'short_description' => 'Central landmark square in Birtamod Municipality, Jhapa.',
                'description' => 'Historic central junction landmark of Birtamod town.',
                'tags' => ['cultural-heritage' => '0.6500'],
                'aliases' => ['मुक्ति चोक'],
            ],
            [
                'osm' => ['node', 10830522206],
                'destination' => 'kohalpur-np',
                'category' => 'parks-and-gardens',
                'name' => 'Round Park, Chauraha',
                'local_name' => 'कोहलपुर चौराहा पार्क',
                'short_description' => 'Central landscaped roundabout park at Kohalpur’s highway crossroads.',
                'description' => 'Civic green landmark at the intersection of the East–West and Ratna highways in Kohalpur.',
                'tags' => ['garden-design' => '0.7000'],
                'aliases' => ['कोहलपुर चौराहा पार्क'],
            ],
        ];

        foreach ($landmarks as $item) {
            [$osmType, $osmId] = $item['osm'];
            $place = Place::where('osm_type', $osmType)->where('osm_id', $osmId)->first();
            $destination = $destinations[$item['destination']] ?? null;
            $category = $categories[$item['category']] ?? null;
            if (! $place || ! $destination || ! $category) {
                throw new RuntimeException("Missing source place/destination/category for {$item['name']}");
            }

            $attraction = $promoter->promote($place, [
                'destination_id' => $destination->id,
                'category_id' => $category->id,
                'name' => $item['name'],
            ], $admin);

            // Never overwrite an attraction that has already been marked verified by an admin.
            if ($attraction->verification_status === 'verified') {
                continue;
            }

            $updates = array_filter([
                'canonical_name' => $item['name'],
                'local_name' => $item['local_name'] ?? null,
                'wikidata_id' => $item['wikidata_id'] ?? null,
                'geonames_id' => $item['geonames_id'] ?? null,
                'ntb_reference' => $item['ntb_reference'] ?? null,
                'short_description' => $item['short_description'] ?? null,
                'description' => $item['description'] ?? $attraction->description,
                'visitor_notes' => $item['visitor_notes'] ?? null,
                'website' => $item['website'] ?? $attraction->website,
                'phone' => $item['phone'] ?? $attraction->phone,
                'entrance_fee' => $item['entrance_fee'] ?? null,
                'fee_currency' => isset($item['entrance_fee']) ? ($item['fee_currency'] ?? 'NPR') : $attraction->fee_currency,
                'fee_basis' => $item['fee_basis'] ?? $attraction->fee_basis,
                'fee_source_notes' => $item['fee_source_notes'] ?? null,
                'verification_status' => 'needs_review',
                'readiness_status' => 'needs_review',
                'reviewed_by_user_id' => $admin->id,
            ], fn ($v) => $v !== null && $v !== '');

            $attraction->forceFill($updates)->save();

            $syncTags = [];
            foreach ($item['tags'] ?? [] as $tagSlug => $weight) {
                if (isset($tags[$tagSlug])) {
                    $syncTags[$tags[$tagSlug]->id] = ['weight' => $weight];
                }
            }
            if ($syncTags !== []) {
                $attraction->tags()->syncWithoutDetaching($syncTags);
            }

            if (! empty($item['media'])) {
                $this->syncMedia($attraction->id, null, $item['media'], $admin);
            }
            $this->syncAliases('attraction', $attraction->id, $attraction->name, $item['aliases'] ?? [], 'osm', $normalizer);
            $precedence->recordCuratedProvenance(
                $attraction,
                array_keys(array_intersect_key($updates, array_flip(['name', 'description', 'short_description', 'wikidata_id', 'geonames_id', 'entrance_fee', 'website', 'phone']))),
                $admin,
                'Verified geographic identity from OSM/Wikidata; schedule/fee requires final field review before itinerary inclusion.'
            );
        }
    }

    /**
     * @param  array<string, InterestTag>  $tags
     */
    private function enrichImportedChitwanNationalPark(User $admin, array $tags, PlaceNameNormalizer $normalizer): void
    {
        $chitwan = Attraction::where('wikidata_id', 'Q1075023')->first();
        if (! $chitwan) {
            return;
        }
        $chitwan->forceFill([
            'canonical_name' => 'Chitwan National Park',
            'local_name' => 'चितवन राष्ट्रिय निकुञ्ज',
            'short_description' => 'UNESCO World Heritage subtropical wildlife park protecting one-horned rhinoceros, Bengal tigers, and gharials.',
            'verification_status' => 'needs_review',
            'readiness_status' => 'needs_review',
            'reviewed_by_user_id' => $admin->id,
        ])->save();
        $chitwan->tags()->syncWithoutDetaching([
            $tags['wildlife-and-safari']->id => ['weight' => '1.0000'],
            $tags['cultural-heritage']->id => ['weight' => '0.8000'],
        ]);
        $this->syncMedia(
            $chitwan->id,
            null,
            $this->commonsMedia('https://thumb.wikimedia.org/wikipedia/commons/thumb/8/82/Chitwan_swamp.jpg/960px-Chitwan_swamp.jpg', 'https://commons.wikimedia.org/wiki/File:Chitwan_swamp.jpg', 'Vadim Tolbatov', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0', 'Wetland forest habitat inside Chitwan National Park'),
            $admin
        );
        $this->syncAliases('attraction', $chitwan->id, $chitwan->name, ['चितवन राष्ट्रिय निकुञ्ज', 'Chitwan NP', 'Kasara Park Headquarters'], 'official_authority', $normalizer);
    }

    /**
     * @return array<string, mixed>
     */
    private function commonsMedia(
        string $sourceUrl,
        string $commonsPageUrl,
        string $creator,
        string $license,
        ?string $licenseUrl,
        string $caption
    ): array {
        return [
            'source_url' => $sourceUrl,
            'provider' => 'wikimedia_commons',
            'provider_id' => basename((string) parse_url($commonsPageUrl, PHP_URL_PATH)),
            'creator_name' => $creator,
            'license' => $license,
            'license_url' => $licenseUrl,
            'attribution_text' => sprintf('%s · %s · Wikimedia Commons (%s)', $creator, $license, $commonsPageUrl),
            'caption' => $caption,
            'alt_text' => $caption,
        ];
    }

    /**
     * @param  array<string, mixed>  $media
     */
    private function syncMedia(?int $attractionId, ?int $destinationId, array $media, User $admin): void
    {
        PlaceMedia::updateOrCreate(
            [
                'attraction_id' => $attractionId,
                'destination_id' => $destinationId,
                'source_url' => $media['source_url'],
            ],
            [
                'media_type' => 'photo',
                'local_storage_permitted' => false,
                'license' => $media['license'],
                'license_url' => $media['license_url'],
                'creator_name' => $media['creator_name'],
                'attribution_text' => Str::limit($media['attribution_text'], 500, ''),
                'provider' => $media['provider'],
                'provider_id' => $media['provider_id'],
                'retrieved_at' => now(),
                'verified_at' => Carbon::parse(self::REVIEW_DATE),
                'verified_by_user_id' => $admin->id,
                'is_primary' => true,
                'is_active' => true,
                'caption' => $media['caption'],
                'alt_text' => $media['alt_text'],
            ]
        );
    }

    /**
     * @param  list<string>  $aliases
     */
    private function syncAliases(string $entityType, int $entityId, string $primaryName, array $aliases, string $provider, PlaceNameNormalizer $normalizer): void
    {
        foreach (array_filter(array_unique($aliases)) as $alias) {
            if (strcasecmp($alias, $primaryName) === 0) {
                continue;
            }
            $type = $normalizer->containsDevanagari((string) $alias) ? 'local' : 'alternate';
            PlaceAlias::firstOrCreate(
                [
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'normalized_alias' => $normalizer->normalizeForComparison($alias),
                    'alias_type' => $type,
                ],
                [
                    'alias' => $alias,
                    'locale' => $type === 'local' ? 'ne' : 'en',
                    'source_provider' => $provider,
                    'is_preferred' => $type === 'local',
                    'is_reviewed' => true,
                ]
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function uniformWeek(string $opensAt, string $closesAt): array
    {
        return array_map(fn (int $day) => [
            'day_of_week' => $day,
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
            'is_closed' => false,
            'is_all_day' => false,
            'closes_next_day' => false,
        ], range(0, 6));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function allDayWeek(): array
    {
        return array_map(fn (int $day) => [
            'day_of_week' => $day,
            'opens_at' => null,
            'closes_at' => null,
            'is_closed' => false,
            'is_all_day' => true,
            'closes_next_day' => false,
        ], range(0, 6));
    }

    /**
     * @param  array<int, array{0: string, 1: string}|null>  $schedule
     * @return list<array<string, mixed>>
     */
    private function customWeek(array $schedule): array
    {
        $rows = [];
        foreach (range(0, 6) as $day) {
            $window = $schedule[$day] ?? null;
            if ($window === null) {
                $rows[] = ['day_of_week' => $day, 'opens_at' => null, 'closes_at' => null, 'is_closed' => true, 'is_all_day' => false, 'closes_next_day' => false];
            } else {
                $rows[] = ['day_of_week' => $day, 'opens_at' => $window[0], 'closes_at' => $window[1], 'is_closed' => false, 'is_all_day' => false, 'closes_next_day' => false];
            }
        }

        return $rows;
    }

    private function assertReady(Attraction $attraction, PlanningReadinessService $readiness): void
    {
        $result = $readiness->check($attraction);
        if (! $result['ready']) {
            $msgs = implode(' | ', array_column($result['missing'], 'message'));
            throw new RuntimeException("Attraction '{$attraction->name}' failed readiness verification: {$msgs}");
        }
    }
}
