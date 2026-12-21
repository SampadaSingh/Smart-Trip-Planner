<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\TrekkingRoute;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminModalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const MODAL = ['X-Admin-Modal' => '1', 'X-Requested-With' => 'XMLHttpRequest'];

    public static function fragments(): array
    {
        return [
            'user details' => ['user'],
            'destination details' => ['destination.show'],
            'destination create' => ['destination.create'],
            'destination edit' => ['destination.edit'],
            'place details' => ['place.show'],
            'place edit' => ['place.edit'],
            'trek details' => ['trek.show'],
            'trek create' => ['trek.create'],
            'trek edit' => ['trek.edit'],
            'transport mode editor' => ['reference.mode'],
            'category editor' => ['reference.category'],
        ];
    }

    #[DataProvider('fragments')]
    public function test_modal_fragments_render_without_the_layout_and_keep_a_full_page_fallback(string $key): void
    {
        $url = $this->fragmentUrl($key);
        $admin = $this->admin();

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url, self::MODAL)->assertForbidden();

        $fragment = $this->actingAs($admin)->get($url, self::MODAL)->assertOk()->getContent();
        $this->assertStringNotContainsString('<html', $fragment);
        $this->assertStringNotContainsString('Administrator navigation', $fragment);
        $this->assertStringContainsString('admin-modal-footer', $fragment);
        $this->assertStringContainsString('data-modal-close', $fragment);

        // Forms inside a modal carry the CSRF token and are flagged for in-modal submission.
        $dom = $this->dom($fragment);
        foreach (iterator_to_array($dom->query('//form[@method="POST"]')) as $form) {
            $this->assertSame(1, $dom->query('.//input[@name="_token"]', $form)->length);
            $this->assertTrue($form->hasAttribute('data-modal-form') || $form->hasAttribute('data-confirm'));
        }

        // Without JavaScript the same URL is a normal admin page whose Cancel/Back is a link.
        $page = $this->dom($this->actingAs($admin)->get($url)->assertOk()->getContent());
        $this->assertSame(1, $page->query('//nav[@aria-label="Administrator navigation"]')->length);
        $this->assertSame(1, $page->query('//main//section[contains(@class,"admin-modal-page")]')->length);
        $this->assertSame(0, $page->query('//main//*[@data-modal-close]')->length);
        $this->assertGreaterThanOrEqual(1, $page->query('//main//footer[contains(@class,"admin-modal-footer")]/a[contains(@class,"admin-btn-secondary")]')->length);
    }

    public function test_listing_pages_open_records_in_modals_instead_of_inline_forms(): void
    {
        $admin = $this->admin();
        $destination = $this->destination();
        $trek = TrekkingRoute::create(['name' => 'Mardi Himal', 'slug' => 'mardi-himal', 'route_type' => 'trek', 'is_active' => true]);

        $destinations = $this->dom($this->actingAs($admin)->get(route('admin.destinations.index'))->assertOk()->getContent());
        $this->assertSame(1, $destinations->query('//a[@data-modal-url="'.route('admin.destinations.create').'"]')->length);
        $this->assertSame(1, $destinations->query('//a[@data-modal-url="'.route('admin.destinations.edit', $destination).'"]')->length);
        $this->assertSame(0, $destinations->query('//main//form[@method="POST"]')->length, 'No add/edit form is rendered on the listing page.');

        $treks = $this->dom($this->actingAs($admin)->get(route('admin.trekking-packages.index'))->assertOk()->getContent());
        $this->assertSame(1, $treks->query('//a[@data-modal-url="'.route('admin.trekking-packages.edit', $trek).'"]')->length);
        $this->assertSame(1, $treks->query('//a[@data-modal-url="'.route('admin.trekking-packages.create').'"]')->length);
    }

    public function test_destination_saves_from_the_modal_return_json_validation_errors_and_redirect_on_success(): void
    {
        $admin = $this->admin();
        $destination = $this->destination();
        $listing = route('admin.destinations.index', ['q' => 'Bandi', 'page' => 1]);

        $this->actingAs($admin)->from($listing)
            ->putJson(route('admin.geographic.destinations.update', $destination), ['name' => '', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->actingAs($admin)->from($listing)
            ->put(route('admin.geographic.destinations.update', $destination), ['name' => 'Bandipur Bazaar', 'destination_type' => 'town', 'country_code' => 'np', 'is_active' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertRedirect($listing)->assertSessionHas('status');

        $this->assertDatabaseHas('destinations', ['id' => $destination->id, 'name' => 'Bandipur Bazaar', 'destination_type' => 'town', 'country_code' => 'NP']);
    }

    public function test_trekking_packages_can_be_created_and_updated_by_administrators_only(): void
    {
        $admin = $this->admin();
        $payload = ['name' => 'Khopra Ridge', 'route_type' => 'trek', 'difficulty' => 'moderate', 'region' => 'Gandaki', 'typical_days' => 6, 'start_name' => 'Galeshwor', 'end_name' => 'Tatopani', 'is_active' => 0];

        $this->actingAs(User::factory()->create())->post(route('admin.trekking-packages.store'), $payload)->assertForbidden();
        $this->assertDatabaseCount('trekking_routes', 0);

        $this->actingAs($admin)->postJson(route('admin.trekking-packages.store'), ['difficulty' => 'extreme'] + $payload)
            ->assertStatus(422)->assertJsonValidationErrors('difficulty');

        $this->actingAs($admin)->from(route('admin.trekking-packages.index'))->post(route('admin.trekking-packages.store'), $payload)
            ->assertRedirect(route('admin.trekking-packages.index'))->assertSessionHas('status');
        $trek = TrekkingRoute::where('name', 'Khopra Ridge')->firstOrFail();
        $this->assertSame('khopra-ridge', $trek->slug);
        $this->assertFalse($trek->is_active);

        $this->actingAs($admin)->from(route('admin.trekking-packages.index'))
            ->put(route('admin.trekking-packages.update', $trek), ['is_active' => 1, 'typical_days' => 7] + $payload)
            ->assertRedirect(route('admin.trekking-packages.index'));
        $this->assertTrue($trek->fresh()->is_active);
        $this->assertSame(7, $trek->fresh()->typical_days);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $admin->id, 'action' => 'trekking.package.updated', 'entity_id' => $trek->id]);
    }

    public function test_place_quick_edit_uses_the_existing_attraction_update_and_keeps_unsent_fields(): void
    {
        $admin = $this->admin();
        $place = $this->attraction(['short_description' => 'Hilltop viewpoint', 'estimated_visit_minutes' => 90]);

        $form = $this->dom($this->actingAs($admin)->get(route('admin.places.edit', $place), self::MODAL)->assertOk()->getContent());
        $this->assertSame(1, $form->query('//form[@action="'.route('admin.geographic.attractions.update', $place).'"]//input[@name="_method"][@value="PUT"]')->length);

        $this->actingAs($admin)->putJson(route('admin.geographic.attractions.update', $place), [
            'name' => 'Thani Mai Temple', 'destination_id' => $place->destination_id, 'verification_status' => 'needs_review', 'is_active' => 1,
        ])->assertStatus(302);

        $fresh = $place->fresh();
        $this->assertSame('Thani Mai Temple', $fresh->name);
        $this->assertSame('needs_review', $fresh->verification_status);
        $this->assertSame('Hilltop viewpoint', $fresh->short_description);
        $this->assertSame(90, (int) $fresh->estimated_visit_minutes);
    }

    private function fragmentUrl(string $key): string
    {
        return match ($key) {
            'user' => route('admin.users.show', User::factory()->create()->id),
            'destination.show' => route('admin.destinations.show', $this->destination()),
            'destination.create' => route('admin.destinations.create'),
            'destination.edit' => route('admin.destinations.edit', $this->destination()),
            'place.show' => route('admin.places.show', $this->attraction()),
            'place.edit' => route('admin.places.edit', $this->attraction()),
            'trek.show' => route('admin.trekking-packages.show', TrekkingRoute::create(['name' => 'Poon Hill', 'slug' => 'poon-hill', 'route_type' => 'trek'])),
            'trek.create' => route('admin.trekking-packages.create'),
            'trek.edit' => route('admin.trekking-packages.edit', TrekkingRoute::create(['name' => 'Poon Hill', 'slug' => 'poon-hill', 'route_type' => 'trek'])),
            'reference.mode' => route('admin.geographic.references.create', 'transport-modes'),
            'reference.category' => route('admin.geographic.references.create', 'categories'),
        };
    }

    private function destination(): Destination
    {
        return Destination::create(['name' => 'Bandipur', 'slug' => 'bandipur-'.uniqid(), 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
    }

    private function attraction(array $attributes = []): Attraction
    {
        return Attraction::create($attributes + [
            'destination_id' => $this->destination()->id, 'name' => 'Thani Mai', 'slug' => 'thani-mai-'.uniqid(), 'place_type' => 'attraction',
            'verification_status' => 'unverified', 'is_active' => true,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }
}
