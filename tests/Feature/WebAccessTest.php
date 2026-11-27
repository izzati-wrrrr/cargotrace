<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class WebAccessTest extends TestCase
{
    use CreatesFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite(); // test tidak membutuhkan hasil build CSS/JS
        $this->seedRates();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        foreach (['/dashboard', '/shipments', '/tracking', '/reports'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_customer_cannot_open_staff_or_admin_pages(): void
    {
        $customer = $this->makeUser('customer');

        foreach (['/exceptions', '/reports', '/carriers', '/locations', '/users', '/audit-log', '/settings'] as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }
    }

    public function test_operator_cannot_open_admin_pages_but_can_open_staff_pages(): void
    {
        $operator = $this->makeUser('operator');

        foreach (['/carriers', '/locations', '/users', '/audit-log', '/settings'] as $url) {
            $this->actingAs($operator)->get($url)->assertForbidden();
        }

        foreach (['/dashboard', '/shipments', '/tracking', '/exceptions', '/reports'] as $url) {
            $this->actingAs($operator)->get($url)->assertOk();
        }
    }

    public function test_admin_can_open_every_page(): void
    {
        $admin = $this->makeUser('admin');

        foreach (['/dashboard', '/shipments', '/tracking', '/exceptions', '/reports', '/carriers', '/locations', '/users', '/audit-log', '/settings', '/notifications'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_customer_cannot_open_someone_elses_shipment_page(): void
    {
        $other = $this->makeShipment();

        $this->actingAs($this->makeUser('customer'))
            ->get("/shipments/{$other->id}")
            ->assertForbidden();
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $user = $this->makeUser('customer', ['is_active' => false]);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');
    }

    public function test_web_login_with_valid_credentials(): void
    {
        $user = $this->makeUser('admin', ['email' => 'admin.uji@test.local']);

        $this->post('/login', ['email' => 'admin.uji@test.local', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_web_login_with_wrong_password_fails(): void
    {
        $this->makeUser('admin', ['email' => 'admin.uji@test.local']);

        $this->post('/login', ['email' => 'admin.uji@test.local', 'password' => 'salah'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_web_register_cannot_choose_a_role(): void
    {
        $this->post('/register', [
            'name' => 'Pendaftar Web',
            'email' => 'web.baru@test.local',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => 'admin',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame('customer', User::where('email', 'web.baru@test.local')->value('role'));
    }
}