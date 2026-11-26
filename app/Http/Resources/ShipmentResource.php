<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_number' => $this->shipment_number,
            'status' => $this->current_status->value,
            'delay_severity' => $this->delay_severity?->value ?? 'NONE',
            'customer' => $this->whenLoaded('customer', fn () => ['id' => $this->customer->id, 'name' => $this->customer->name]),
            'carrier' => new CarrierResource($this->whenLoaded('carrier')),
            'origin' => new LocationResource($this->whenLoaded('origin')),
            'destination' => new LocationResource($this->whenLoaded('destination')),
            'cargo_type' => $this->cargo_type,
            'weight_kg' => (float) $this->weight_kg,
            'volume_cbm' => $this->volume_cbm !== null ? (float) $this->volume_cbm : null,
            'freight' => $this->freight_amount !== null
                ? ['amount' => (float) $this->freight_amount, 'currency' => $this->currency_code]
                : null,
            'expected_departure_at' => $this->expected_departure_at?->toIso8601String(),
            'expected_arrival_at' => $this->expected_arrival_at?->toIso8601String(),
            'estimated_arrival_at' => $this->estimated_arrival_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'description' => $i->description,
                'quantity' => $i->quantity,
                'weight_kg' => $i->weight_kg !== null ? (float) $i->weight_kg : null,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}