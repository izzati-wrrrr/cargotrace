<?php

namespace Tests\Concerns;

use App\Enums\ShipmentStatus;
use App\Models\Carrier;
use App\Models\Currency;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShipmentService;
use Illuminate\Support\Str;

/** Pembuat data contoh untuk test. Semua data dibuat lewat model dan service yang sama dengan aplikasi. */
trait CreatesFixtures
{
    protected function makeUser(string $role = 'customer', array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role) . ' ' . Str::random(4),
            'email' => $role . '.' . Str::lower(Str::random(8)) . '@test.local',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ], $attributes));
    }

    protected function makeCarrier(array $attributes = []): Carrier
    {
        return Carrier::create(array_merge([
            'name' => 'Carrier ' . Str::random(4),
            'code' => strtoupper(Str::random(5)),
            'is_active' => true,
        ], $attributes));
    }

    protected function makeLocation(array $attributes = []): Location
    {
        return Location::create(array_merge([
            'name' => 'Port ' . Str::random(5),
            'city' => 'Test City',
            'country_code' => 'ID',
            'type' => 'PORT',
            'latitude' => -6.1,
            'longitude' => 106.8,
        ], $attributes));
    }

    /** Kurs contoh yang masih baru, supaya aplikasi tidak memanggil API kurs saat test. */
    protected function seedRates(): void
    {
        foreach (['USD' => 1, 'IDR' => 16000, 'EUR' => 0.92] as $code => $rate) {
            Currency::create(['code' => $code, 'rate' => $rate, 'fetched_at' => now()]);
        }
    }

    protected function shipmentPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->makeUser('customer')->id,
            'carrier_id' => $this->makeCarrier()->id,
            'origin_location_id' => $this->makeLocation()->id,
            'destination_location_id' => $this->makeLocation(['country_code' => 'NL'])->id,
            'cargo_type' => 'Elektronik',
            'weight_kg' => 1000,
            'volume_cbm' => 10,
            'freight_amount' => 1200,
            'currency_code' => 'EUR',
            'expected_departure_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'expected_arrival_at' => now()->addDays(30)->format('Y-m-d H:i:s'),
            'items' => [['description' => 'Laptop', 'quantity' => 10, 'weight_kg' => 500]],
        ], $overrides);
    }

    protected function makeShipment(array $overrides = []): Shipment
    {
        $payload = $this->shipmentPayload($overrides);
        $items = $payload['items'];
        unset($payload['items']);

        return app(ShipmentService::class)->create($payload, $items, $this->makeUser('operator'))->fresh();
    }

    /** Memajukan shipment lewat alur status yang sah sampai status tujuan. */
    protected function advanceTo(Shipment $shipment, ShipmentStatus $target): Shipment
    {
        $actor = $this->makeUser('operator');
        $path = [ShipmentStatus::Booked, ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::Delivered];

        foreach ($path as $step) {
            if ($shipment->fresh()->current_status === $target) {
                break;
            }

            app(ShipmentService::class)->changeStatus($shipment, $step, $actor);
        }

        return $shipment->fresh();
    }
}