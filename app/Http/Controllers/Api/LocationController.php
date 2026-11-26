<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['PORT', 'CITY', 'WAREHOUSE'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $locations = Location::query()
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$v}%")
                ->orWhere('city', 'like', "%{$v}%")
                ->orWhere('country_code', 'like', "%{$v}%")))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->orderBy('country_code')
            ->orderBy('name')
            ->paginate($f['per_page'] ?? 15)
            ->withQueryString();

        return LocationResource::collection($locations);
    }

    /** Hanya admin (dibatasi middleware role di routes/api.php). */
    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'country_code' => strtoupper((string) $request->input('country_code')),
            'type' => strtoupper((string) $request->input('type')),
        ]);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('locations', 'name')->where('country_code', $request->input('country_code')),
            ],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'type' => ['required', Rule::in(['PORT', 'CITY', 'WAREHOUSE'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'name.unique' => 'Lokasi dengan nama dan negara yang sama sudah ada.',
        ]);

        return (new LocationResource(Location::create($data)))->response()->setStatusCode(201);
    }
}