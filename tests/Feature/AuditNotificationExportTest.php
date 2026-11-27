<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Carrier;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class AuditNotificationExportTest extends TestCase
{
    use CreatesFixtures;

    public function test_changes_are_written_to_the_audit_log(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        $carrier = Carrier::create(['name' => 'Lama', 'code' => 'AUD1', 'is_active' => true]);
        $carrier->update(['name' => 'Baru']);

        $created = AuditLog::where('entity_type', 'Carrier')->where('action', 'created')->first();
        $updated = AuditLog::where('entity_type', 'Carrier')->where('action', 'updated')->first();

        $this->assertSame($admin->id, $created->user_id);
        $this->assertSame('Lama', $updated->old_values['name']);
        $this->assertSame('Baru', $updated->new_values['name']);
    }

    public function test_passwords_are_never_written_to_the_audit_log(): void
    {
        $this->makeUser('customer');

        $log = AuditLog::where('entity_type', 'User')->where('action', 'created')->first();

        $this->assertNotNull($log);
        $this->assertArrayNotHasKey('password', $log->new_values);
    }

    public function test_customer_is_notified_when_status_changes_but_the_actor_is_not(): void
    {
        $customer = $this->makeUser('customer');
        $shipment = $this->makeShipment(['customer_id' => $customer->id]);
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => 'BOOKED'])->assertOk();

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_exception_report_notifies_customer_and_other_staff(): void
    {
        $customer = $this->makeUser('customer');
        $shipment = $this->makeShipment(['customer_id' => $customer->id]);
        $admin = $this->makeUser('admin');
        $operator = $this->makeUser('operator');
        Sanctum::actingAs($admin);

        $this->postJson("/api/shipments/{$shipment->id}/exceptions", [
            'type' => 'CUSTOMS_HOLD',
            'severity' => 'MEDIUM',
            'detected_at' => now()->format('Y-m-d H:i:s'),
        ])->assertCreated();

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame(1, $operator->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_exception_rules_are_enforced(): void
    {
        $customer = $this->makeUser('customer');
        $shipment = $this->makeShipment(['customer_id' => $customer->id]);
        $payload = ['type' => 'CUSTOMS_HOLD', 'severity' => 'LOW', 'detected_at' => now()->format('Y-m-d H:i:s')];

        // Customer boleh melihat, tetapi tidak boleh melaporkan.
        Sanctum::actingAs($customer);
        $this->getJson("/api/shipments/{$shipment->id}/exceptions")->assertOk();
        $this->postJson("/api/shipments/{$shipment->id}/exceptions", $payload)->assertForbidden();

        Sanctum::actingAs($this->makeUser('operator'));
        $id = $this->postJson("/api/shipments/{$shipment->id}/exceptions", $payload)->assertCreated()->json('data.id');

        // RESOLVED wajib disertai catatan, dan RESOLVED adalah status akhir.
        $this->patchJson("/api/exceptions/{$id}", ['new_status' => 'RESOLVED'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson("/api/exceptions/{$id}", ['new_status' => 'RESOLVED', 'note' => 'Selesai'])->assertOk();
        $this->patchJson("/api/exceptions/{$id}", ['new_status' => 'INVESTIGATING'])->assertUnprocessable();
    }

    public function test_notifications_belong_to_their_owner(): void
    {
        $this->withoutVite();
        $this->seedRates();

        $customer = $this->makeUser('customer');
        $shipment = $this->makeShipment(['customer_id' => $customer->id]);
        Sanctum::actingAs($this->makeUser('admin'));
        $this->postJson("/api/shipments/{$shipment->id}/status", ['status' => 'BOOKED'])->assertOk();

        $notification = $customer->notifications()->first();

        $this->actingAs($this->makeUser('customer'))->get("/notifications/{$notification->id}/open")->assertNotFound();
        $this->actingAs($customer)->get("/notifications/{$notification->id}/open")->assertRedirect(route('shipments.show', $shipment));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_csv_export_neutralizes_spreadsheet_formulas(): void
    {
        $this->seedRates();
        $customer = $this->makeUser('customer', ['name' => '=HYPERLINK("http://contoh.test")']);
        $this->makeShipment(['customer_id' => $customer->id]);

        $response = $this->actingAs($this->makeUser('admin'))->get('/reports/export')->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Shipment No', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_customer_cannot_export(): void
    {
        $this->actingAs($this->makeUser('customer'))->get('/reports/export')->assertForbidden();
    }
}