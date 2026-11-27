<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class ShipmentStatusTest extends TestCase
{
    use CreatesFixtures;

    public function test_valid_status_flow_is_accepted_and_recorded(): void
    {
        $shipment = $this->makeShipment();
        Sanctum::actingAs($this->makeUser('operator'));

        foreach (['BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'] as $status) {
            $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }

        // 1 event awal + 4 perubahan status
        $this->assertDatabaseCount('tracking_events', 5);
    }

    public function test_skipping_a_status_is_rejected(): void
    {
        $shipment = $this->makeShipment();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => 'IN_TRANSIT'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(ShipmentStatus::Created, $shipment->fresh()->current_status);
    }

    public function test_delivered_shipment_cannot_change_again(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::Delivered);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => 'BOOKED'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_cancellation_is_only_allowed_before_pickup(): void
    {
        Sanctum::actingAs($this->makeUser('operator'));

        $early = $this->makeShipment();
        $this->postJson("/api/shipments/{$early->id}/status", ['status' => 'CANCELLED'])->assertOk();

        $late = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        $this->postJson("/api/shipments/{$late->id}/status", ['status' => 'CANCELLED'])->assertUnprocessable();
    }

    public function test_customer_cannot_change_status(): void
    {
        $customer = $this->makeUser('customer');
        $shipment = $this->makeShipment(['customer_id' => $customer->id]);
        Sanctum::actingAs($customer);

        $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => 'BOOKED'])->assertForbidden();
    }

    public function test_tracking_event_requires_pickup_or_transit_status(): void
    {
        $location = $this->makeLocation();
        $shipment = $this->makeShipment();
        Sanctum::actingAs($this->makeUser('operator'));

        // Waktu dibuat saat dipanggil (bukan di awal), supaya selalu setelah event terakhir shipment.
        $payload = fn () => [
            'event_type' => 'ARRIVED_AT_PORT',
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'location_id' => $location->id,
        ];

        $this->postJson("/api/shipments/{$shipment->id}/tracking", $payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_type');

        $this->advanceTo($shipment, ShipmentStatus::PickedUp);

        $this->postJson("/api/shipments/{$shipment->id}/tracking", $payload())->assertCreated();
    }

    public function test_tracking_event_time_must_be_chronological_and_not_in_the_future(): void
    {
        $location = $this->makeLocation();
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson("/api/shipments/{$shipment->id}/tracking", [
            'event_type' => 'ARRIVED_AT_PORT', 'occurred_at' => now()->subDays(2)->format('Y-m-d H:i:s'), 'location_id' => $location->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('occurred_at');

        $this->postJson("/api/shipments/{$shipment->id}/tracking", [
            'event_type' => 'ARRIVED_AT_PORT', 'occurred_at' => now()->addDay()->format('Y-m-d H:i:s'), 'location_id' => $location->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
    }

    public function test_tracking_event_needs_a_location_or_coordinates(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson("/api/shipments/{$shipment->id}/tracking", [
            'event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->format('Y-m-d H:i:s'),
        ])->assertUnprocessable()->assertJsonValidationErrors('location_id');

        $this->postJson("/api/shipments/{$shipment->id}/tracking", [
            'event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->format('Y-m-d H:i:s'), 'latitude' => -1.5, 'longitude' => 105,
        ])->assertCreated();
    }

    public function test_customers_can_read_tracking_only_for_their_own_shipment(): void
    {
        $customer = $this->makeUser('customer');
        $own = $this->makeShipment(['customer_id' => $customer->id]);
        $foreign = $this->makeShipment();
        Sanctum::actingAs($customer);

        $this->getJson("/api/shipments/{$own->id}/tracking")->assertOk();
        $this->getJson("/api/shipments/{$foreign->id}/tracking")->assertForbidden();
    }
}