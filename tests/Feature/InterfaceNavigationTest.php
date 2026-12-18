<?php

namespace Tests\Feature;

use App\Models\User;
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
        $response->assertSee('Smart Itinerary Planner')->assertDontSee('Smart Travel Planner');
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
        $active = $dom->query('//nav[@aria-label="Administrator navigation"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Account security', trim($active->item(0)->textContent));
        $this->assertSame(1, $dom->query('//button[@aria-controls="workspaceNavigation"]')->length);
        $response->assertSee(route('logout'), false)->assertSee('name="_token"', false);
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }
}
