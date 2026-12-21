<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Trip;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterfaceNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_navigation_has_a_skip_target_and_accessible_no_script_fallback(): void
    {
        $response = $this->get(route('landing'))->assertOk();
        $dom = $this->dom($response->getContent());

        $this->assertSame(1, $dom->query('//a[@href="#main-content"]')->length);
        $this->assertSame(1, $dom->query('//main[@id="main-content"][@tabindex="-1"]')->length);
        $this->assertSame(1, $dom->query('//button[@aria-controls="primaryNavigation"][@aria-expanded="false"][@hidden]')->length);
        $this->assertSame(1, $dom->query('//*[@id="primaryNavigation"][not(@hidden)]')->length);
        $this->assertSame(0, $dom->query('//*[@data-bs-toggle]')->length);
        $response->assertSee('Smart Trip Planner')->assertDontSee('Smart Travel Planner');
    }

    public function test_traveler_navigation_marks_the_actual_profile_and_security_pages_current(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get(route('traveler.profile'))->assertOk();
        $dom = $this->dom($response->getContent());

        $active = $dom->query('//nav[@aria-label="Traveler navigation"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Profile', trim($active->item(0)->textContent));

        $response = $this->get(route('account.password.edit'))->assertOk();
        $active = $this->dom($response->getContent())->query('//nav[@aria-label="Traveler navigation"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Account security', trim($active->item(0)->textContent));
    }

    public function test_admin_security_page_retains_admin_navigation_and_logout_form(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();

        $response = $this->actingAs($user)->get(route('account.password.edit'))->assertOk();
        $dom = $this->dom($response->getContent());
        $this->assertSame(1, $dom->query('//nav[@aria-label="Administrator navigation"]')->length);
        $active = $dom->query('//nav[@aria-label="Administrator account"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Account security', trim($active->item(0)->textContent));
        $this->assertSame(1, $dom->query('//button[@aria-controls="adminSidebar"]')->length);
        $response->assertSee(route('logout'), false)->assertSee('name="_token"', false);
    }

    public function test_workspace_calendar_shows_current_date_and_only_the_travelers_trips(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-07 23:00:00', 'Asia/Kathmandu'));
        $owner = User::factory()->create();
        $other = User::factory()->create();
        foreach ([[$owner, 'My calendar trip'], [$other, 'Other traveler private trip']] as [$user, $title]) {
            Trip::create(['user_id' => $user->id, 'title' => $title, 'start_date' => '2026-12-07', 'end_date' => '2026-12-10']);
        }

        $response = $this->actingAs($owner)->get(route('traveler.dashboard'))->assertOk();

        $response->assertSee('Mon, Dec 7, 2026')->assertSee('data-workspace-calendar', false)
            ->assertSee('My calendar trip')->assertDontSee('Other traveler private trip');
        $dom = $this->dom($response->getContent());
        $data = json_decode($dom->query('//script[@data-calendar-config]')->item(0)->textContent, true);
        $this->assertSame('2026-12-07', $data['today']);
        $this->assertCount(1, $data['trips']);
        $this->assertSame('2026-12-10', $data['trips'][0]['end']);
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }
}
