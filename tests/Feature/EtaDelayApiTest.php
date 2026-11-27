<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Setting;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class EtaDelayApiTest extends TestCase
{
    use CreatesFixtures;

    public function test_eta_update_sets_the_delay_severity_at_each_boundary(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        $expected = $shipment->expected_arrival_at;
        Sanctum::actingAs($this->makeUser('operator'));

        // [menit setelah jadwal, hasil yang diharapkan]
        $cases = [[-120, 'NONE'], [180, 'LOW'], [360, 'LOW'], [361, 'MEDIUM'], [1440, 'MEDIUM'], [1441, 'HIGH']];

        foreach ($cases as [$minutes, $severity]) {
            $this->patchJson("/api/shipments/{$shipment->id}/eta", [
                'estimated_arrival_at' => $expected->copy()->addMinutes($minutes)->format('Y-m-d H:i:s'),
                'reason' => 'Uji batas',
            ])->assertOk()->assertJsonPath('data.delay_severity', $severity);
        }
    }

    public function test_thresholds_from_settings_are_used(): void
    {
        Setting::create(['key' => 'delay_low_hours', 'value' => '2']);
        Setting::create(['key' => 'delay_medium_hours', 'value' => '12']);

        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}/eta", [
            'estimated_arrival_at' => $shipment->expected_arrival_at->copy()->addHours(3)->format('Y-m-d H:i:s'),
            'reason' => 'Uji threshold',
        ])->assertOk()->assertJsonPath('data.delay_severity', 'MEDIUM');
    }

    public function test_eta_change_is_recorded_in_the_timeline(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::InTransit);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}/eta", [
            'estimated_arrival_at' => $shipment->expected_arrival_at->copy()->addHours(3)->format('Y-m-d H:i:s'),
            'reason' => 'Antrean pelabuhan',
        ])->assertOk();

        $this->assertDatabaseHas('tracking_events', ['shipment_id' => $shipment->id, 'event_type' => 'ETA_UPDATED']);
    }

    public function test_eta_cannot_be_changed_before_pickup(): void
    {
        $shipment = $this->makeShipment();
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}/eta", [
            'estimated_arrival_at' => $shipment->expected_arrival_at->copy()->addHours(3)->format('Y-m-d H:i:s'),
            'reason' => 'Terlalu dini',
        ])->assertForbidden();
    }

    public function test_eta_requires_a_reason(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::PickedUp);
        Sanctum::actingAs($this->makeUser('operator'));

        $this->patchJson("/api/shipments/{$shipment->id}/eta", [
            'estimated_arrival_at' => $shipment->expected_arrival_at->copy()->addHours(3)->format('Y-m-d H:i:s'),
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    public function test_delivery_records_the_actual_arrival_as_eta(): void
    {
        $shipment = $this->advanceTo($this->makeShipment(), ShipmentStatus::Delivered)->fresh();

        // Tiba jauh sebelum jadwal (jadwal 30 hari lagi), jadi tidak terlambat.
        $this->assertSame('NONE', $shipment->delay_severity->value);
        $this->assertTrue($shipment->estimated_arrival_at->lt($shipment->expected_arrival_at));
    }
}