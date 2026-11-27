<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class ShipmentApiTest extends TestCase
{
    use CreatesFixtures;

    public function test_staff_can_create_a_shipment(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('operator'));

        $response = $this->postJson('/api/shipments', $this->shipmentPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'CREATED')
            ->assertJsonPath('data.delay_severity', 'NONE');

        $this->assertMatchesRegularExpression('/^SHP-\d{4}-\d{6}$/', $response->json('data.shipment_number'));
        $this->assertDatabaseHas('tracking_events', ['shipment_id' => $response->json('data.id'), 'event_type' => 'CREATED']);
    }

    public function test_create_validates_required_fields(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson('/api/shipments', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'carrier_id', 'cargo_type', 'weight_kg', 'freight_amount', 'currency_code', 'items']);
    }

    public function test_origin_and_destination_must_differ(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('operator'));
        $same = $this->makeLocation()->id;

        $this->postJson('/api/shipments', $this->shipmentPayload(['origin_location_id' => $same, 'destination_location_id' => $same]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('destination_location_id');
    }

    public function test_arrival_must_be_after_departure(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson('/api/shipments', $this->shipmentPayload([
            'expected_departure_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'expected_arrival_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('expected_arrival_at');
    }

    public function test_unknown_currency_is_rejected(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->postJson('/api/shipments', $this->shipmentPayload(['currency_code' => 'XXX']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency_code');
    }

    public function test_customer_cannot_create_a_shipment(): void
    {
        $this->seedRates();
        Sanctum::actingAs($this->makeUser('customer'));

        $this->postJson('/api/shipments', $this->shipmentPayload())->assertForbidden();
    }

    public function test_customer_only_sees_own_shipments(): void
    {
        $mine = $this->makeUser('customer');
        $own = $this->makeShipment(['customer_id' => $mine->id]);
        $foreign = $this->makeShipment();

        Sanctum::actingAs($mine);

        $this->assertSame([$own->id], $this->getJson('/api/shipments')->assertOk()->json('data.*.id'));
        $this->getJson("/api/shipments/{$own->id}")->assertOk();
        $this->getJson("/api/shipments/{$foreign->id}")->assertForbidden();
    }

    public function test_only_admin_can_delete_a_shipment(): void
    {
        $shipment = $this->makeShipment();

        Sanctum::actingAs($this->makeUser('operator'));
        $this->deleteJson("/api/shipments/{$shipment->id}")->assertForbidden();

        Sanctum::actingAs($this->makeUser('admin'));
        $this->deleteJson("/api/shipments/{$shipment->id}")->assertNoContent();

        $this->assertSoftDeleted('shipments', ['id' => $shipment->id]);
    }

    public function test_patch_updates_only_the_sent_fields(): void
    {
        $this->seedRates();
        $shipment = $this->makeShipment();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}", ['cargo_type' => 'Mesin'])
            ->assertOk()
            ->assertJsonPath('data.cargo_type', 'Mesin');

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'cargo_type' => 'Mesin', 'weight_kg' => 1000]);
    }

    public function test_shipment_cannot_be_edited_after_pickup(): void
    {
        $this->seedRates();
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}", ['cargo_type' => 'Mesin'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Shipment yang sudah diambil kurir tidak bisa diedit. Hanya statusnya yang bisa diperbarui.');
    }

    public function test_list_supports_filter_and_pagination(): void
    {
        $this->advanceTo($this->makeShipment(), ShipmentStatus::Booked);
        $this->makeShipment();
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson('/api/shipments')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
        $this->assertCount(1, $this->getJson('/api/shipments?status=BOOKED')->json('data'));
        $this->getJson('/api/shipments?per_page=0')->assertUnprocessable();
    }

    public function test_errors_are_json_and_do_not_leak_internals(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson('/api/shipments/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Data tidak ditemukan.']);

        $this->getJson('/api/tidak-ada')
            ->assertNotFound()
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('exception');
    }
}