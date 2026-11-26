<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CarrierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            // Kontak carrier hanya untuk staf.
            'contact_email' => $this->when($request->user()?->role !== 'customer', $this->contact_email),
            'is_active' => (bool) $this->is_active,
        ];
    }
}