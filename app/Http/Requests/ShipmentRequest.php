<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $shipment = $this->route('shipment'); // null saat buat, model saat ubah

        if ($shipment instanceof Shipment) {
            // inspect()->authorize() melempar 403 beserta pesan dari policy (mis. shipment sudah diambil kurir).
            Gate::inspect('update', $shipment)->authorize();

            return true;
        }

        return $this->user()->can('create', Shipment::class);
    }

    protected function prepareForValidation(): void
    {
        $shipment = $this->route('shipment');

        // PATCH: field yang tidak dikirim memakai nilai shipment saat ini, lalu semua aturan tetap divalidasi.
        if ($this->isMethod('PATCH') && $shipment instanceof Shipment) {
            $shipment->loadMissing('items');

            $this->merge(array_diff_key([
                'customer_id' => $shipment->customer_id,
                'carrier_id' => $shipment->carrier_id,
                'origin_location_id' => $shipment->origin_location_id,
                'destination_location_id' => $shipment->destination_location_id,
                'cargo_type' => $shipment->cargo_type,
                'weight_kg' => $shipment->weight_kg,
                'volume_cbm' => $shipment->volume_cbm,
                'freight_amount' => $shipment->freight_amount,
                'currency_code' => $shipment->currency_code,
                'expected_departure_at' => $shipment->expected_departure_at?->format('Y-m-d H:i:s'),
                'expected_arrival_at' => $shipment->expected_arrival_at?->format('Y-m-d H:i:s'),
                'items' => $shipment->items
                    ->map(fn ($i) => ['description' => $i->description, 'quantity' => $i->quantity, 'weight_kg' => $i->weight_kg])
                    ->all(),
            ], $this->all()));
        }

        $this->merge(['currency_code' => strtoupper((string) $this->input('currency_code'))]);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('users', 'id')->where('role', 'customer')->where('is_active', true)],
            'carrier_id' => ['required', Rule::exists('carriers', 'id')->where('is_active', true)],
            'origin_location_id' => ['required', 'exists:locations,id'],
            'destination_location_id' => ['required', 'exists:locations,id', 'different:origin_location_id'],
            'cargo_type' => ['required', 'string', 'max:100'],
            'weight_kg' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'volume_cbm' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'freight_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'expected_departure_at' => ['required', 'date'],
            'expected_arrival_at' => ['required', 'date', 'after:expected_departure_at'],

            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'destination_location_id.different' => 'Lokasi asal dan tujuan tidak boleh sama.',
            'expected_arrival_at.after' => 'Perkiraan tiba harus setelah perkiraan berangkat.',
            'currency_code.exists' => 'Mata uang tidak dikenal. Pastikan kurs sudah diperbarui di menu Settings.',
            'items.required' => 'Minimal harus ada satu barang.',
            'items.min' => 'Minimal harus ada satu barang.',
        ];
    }
}