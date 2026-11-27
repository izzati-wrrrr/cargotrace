<?php

namespace Tests\Feature;

use App\Services\GeocodingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class GeocodingServiceTest extends TestCase
{
    use CreatesFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seedRates();
        Http::preventStrayRequests();
    }

    private function rotterdam(): array
    {
        return [[
            'lat' => '51.9244',
            'lon' => '4.4777',
            'name' => 'Port of Rotterdam',
            'display_name' => 'Port of Rotterdam, Rotterdam, Netherlands',
            'address' => ['city' => 'Rotterdam', 'country_code' => 'nl'],
        ]];
    }

    public function test_search_returns_normalized_results_and_identifies_the_app(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->rotterdam())]);

        $result = app(GeocodingService::class)->search('Port of Rotterdam');

        $this->assertTrue($result['ok']);
        $this->assertSame('NL', $result['results'][0]['country_code']);
        $this->assertSame('Rotterdam', $result['results'][0]['city']);
        $this->assertEqualsWithDelta(51.9244, $result['results'][0]['latitude'], 0.00001);

        // Kebijakan Nominatim: User-Agent harus mengidentifikasi aplikasi.
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'CargoTrace'));
    }

    public function test_repeated_search_is_served_from_cache(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->rotterdam())]);
        $service = app(GeocodingService::class);

        $service->search('Port of Rotterdam');
        $second = $service->search('port of rotterdam');

        $this->assertTrue($second['cached']);
        Http::assertSentCount(1);
    }

    public function test_service_is_limited_to_one_request_per_second(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->rotterdam())]);
        $service = app(GeocodingService::class);

        $service->search('Port of Rotterdam');
        $second = $service->search('Port of Hamburg');

        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('sibuk', $second['message']);
        Http::assertSentCount(1);
    }

    public function test_connection_failure_returns_a_friendly_message(): void
    {
        Http::fake(function () {
            throw new ConnectionException('timeout');
        });

        $result = app(GeocodingService::class)->search('Port of Rotterdam');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Tidak bisa terhubung', $result['message']);
    }

    public function test_rejection_by_the_service_is_handled(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 429)]);

        $result = app(GeocodingService::class)->search('Port of Rotterdam');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('menolak', $result['message']);
    }

    public function test_results_with_invalid_coordinates_are_discarded(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
            ['lat' => '999', 'lon' => '4.4', 'display_name' => 'Tempat rusak'],
            ['lat' => 'abc', 'lon' => '4.4', 'display_name' => 'Tempat rusak lagi'],
        ])]);

        $result = app(GeocodingService::class)->search('Tempat rusak');

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['results']);
    }

    public function test_short_queries_never_reach_the_service(): void
    {
        Http::fake();

        $result = app(GeocodingService::class)->search('ab');

        $this->assertFalse($result['ok']);
        Http::assertNothingSent();
    }

    public function test_only_admin_can_use_the_search_endpoint(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->rotterdam())]);

        $this->actingAs($this->makeUser('customer'))->getJson('/locations/geocode?q=Rotterdam')->assertForbidden();
        $this->actingAs($this->makeUser('operator'))->getJson('/locations/geocode?q=Rotterdam')->assertForbidden();

        $this->actingAs($this->makeUser('admin'))
            ->getJson('/locations/geocode?q=Rotterdam')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_search_endpoint_validates_the_query(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->getJson('/locations/geocode?q=ab')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }
}