<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Services\ExchangeRateService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class ExchangeRateServiceTest extends TestCase
{
    use CreatesFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests(); // pemanggilan ke internet yang tidak dipalsukan akan gagal
    }

    private function payload(): array
    {
        $rates = ['USD' => 1, 'EUR' => 0.9, 'IDR' => 16000];

        for ($i = 0; $i < 60; $i++) {
            $rates[chr(65 + intdiv($i, 26)) . chr(65 + $i % 26) . 'X'] = 1 + $i;
        }

        return ['result' => 'success', 'rates' => $rates];
    }

    public function test_refresh_stores_rates_from_the_api(): void
    {
        Http::fake([ExchangeRateService::ENDPOINT => Http::response($this->payload())]);

        $result = app(ExchangeRateService::class)->refresh();

        $this->assertTrue($result['ok']);
        $this->assertDatabaseHas('currencies', ['code' => 'IDR']);
        $this->assertSame(63, Currency::count());
    }

    public function test_conversion_goes_through_usd(): void
    {
        Http::fake([ExchangeRateService::ENDPOINT => Http::response($this->payload())]);
        $service = app(ExchangeRateService::class);
        $service->refresh();

        // 100 EUR = 100 / 0.9 USD = 111,11 USD = 1.777.777,78 IDR
        $this->assertEqualsWithDelta(1777777.78, $service->convert(100, 'EUR', 'IDR'), 0.01);
        $this->assertNull($service->convert(100, 'EUR', 'ZZZ'));
    }

    public function test_connection_failure_keeps_old_rates(): void
    {
        $this->seedRates();
        Http::fake(function () {
            throw new ConnectionException('timeout');
        });

        $result = app(ExchangeRateService::class)->refresh(quick: true);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Kurs yang tersimpan tetap dipakai', $result['message']);
        $this->assertDatabaseHas('currencies', ['code' => 'IDR', 'rate' => 16000]);
    }

    public function test_server_error_keeps_old_rates(): void
    {
        $this->seedRates();
        Http::fake([ExchangeRateService::ENDPOINT => Http::response('error', 500)]);

        $result = app(ExchangeRateService::class)->refresh(quick: true);

        $this->assertFalse($result['ok']);
        $this->assertDatabaseHas('currencies', ['code' => 'IDR', 'rate' => 16000]);
    }

    public function test_incomplete_response_does_not_overwrite_rates(): void
    {
        $this->seedRates();
        Http::fake([ExchangeRateService::ENDPOINT => Http::response(['result' => 'success', 'rates' => ['USD' => 1, 'IDR' => 1]])]);

        $result = app(ExchangeRateService::class)->refresh(quick: true);

        $this->assertFalse($result['ok']);
        $this->assertDatabaseHas('currencies', ['code' => 'IDR', 'rate' => 16000]);
    }

    public function test_error_result_from_api_is_rejected(): void
    {
        $this->seedRates();
        Http::fake([ExchangeRateService::ENDPOINT => Http::response(['result' => 'error', 'error-type' => 'quota-reached'])]);

        $this->assertFalse(app(ExchangeRateService::class)->refresh(quick: true)['ok']);
    }

    public function test_fresh_rates_do_not_trigger_an_api_call(): void
    {
        $this->seedRates();
        Http::fake();

        app(ExchangeRateService::class)->ensureFresh();

        Http::assertNothingSent();
    }

    public function test_stale_rates_are_retried_at_most_once_per_hour(): void
    {
        $this->seedRates();
        Currency::query()->update(['fetched_at' => now()->subDays(2)]);
        Http::fake([ExchangeRateService::ENDPOINT => Http::response('error', 500)]);

        $service = app(ExchangeRateService::class);
        $service->ensureFresh();
        $service->ensureFresh();

        Http::assertSentCount(1);
    }
}