<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\DefaultRole;
use Tests\TestCase;

class SecureHeadersTest extends TestCase
{
    public function test_no_other_site_can_frame_a_page_or_learn_its_address(): void
    {
        foreach ([$this->get(route('login')), $this->actingAs($this->userWithRole(DefaultRole::SuperAdministrator))->get(route('projects.index'))] as $page) {
            $page->assertOk()
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'")
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'same-origin');
        }
    }

    /**
     * Several people may share a computer in the site office. "Back" must not show wages after signing out.
     */
    public function test_the_browser_keeps_no_copy_of_a_page_for_employees(): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::SuperAdministrator));

        foreach (['home', 'account', 'projects.index'] as $page) {
            $this->assertStringContainsString('no-store', (string) $this->get(route($page))->headers->get('Cache-Control'), $page);
        }
    }
}
