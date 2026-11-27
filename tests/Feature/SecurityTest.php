<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use CreatesFixtures;

    public function test_security_headers_are_sent_on_web_pages(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_security_headers_are_sent_on_api_errors(): void
    {
        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_web_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', []);
        }

        $this->post('/register', [])->assertStatus(429);
    }

    public function test_delete_dialogs_do_not_embed_raw_names_in_javascript(): void
    {
        $this->withoutVite();
        $this->seedRates();
        $this->makeCarrier(['name' => "x');alert(1);//"]);

        $html = $this->actingAs($this->makeUser('admin'))->get('/carriers')->assertOk()->getContent();

        // Tanda kutip dalam nama harus ditulis sebagai \u0027, bukan tanda kutip biasa.
        $this->assertStringContainsString('\u0027);alert(1);', $html);
        $this->assertStringNotContainsString("confirm('Hapus carrier x&#039;", $html);
    }
}