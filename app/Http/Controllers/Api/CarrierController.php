<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CarrierResource;
use App\Models\Carrier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CarrierController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();

        $carriers = Carrier::query()
            // Selain admin hanya melihat carrier yang aktif.
            ->when(! $user->isAdmin(), fn ($q) => $q->where('is_active', true))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('code', 'like', "%{$v}%")))
            ->orderBy('name')
            ->paginate($f['per_page'] ?? 15)
            ->withQueryString();

        return CarrierResource::collection($carriers);
    }

    /** Hanya admin (dibatasi middleware role di routes/api.php). */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => strtoupper((string) $request->input('code'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'alpha_num', 'max:20', Rule::unique('carriers', 'code')],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $carrier = Carrier::create($data + ['is_active' => true]);

        return (new CarrierResource($carrier))->response()->setStatusCode(201);
    }
}