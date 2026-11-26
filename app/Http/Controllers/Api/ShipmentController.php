<?php

namespace App\Http\Controllers\Api;

use App\Enums\DelaySeverity;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Services\DelayService;
use App\Services\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    private const RELATIONS = ['customer:id,name', 'carrier', 'origin', 'destination', 'items'];

    public function __construct(private ShipmentService $service, private DelayService $delay)
    {
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Shipment::class);

        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ShipmentStatus::class)],
            'delay' => ['nullable', Rule::enum(DelaySeverity::class)],
            'carrier_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();

        $shipments = Shipment::query()
            ->with(['customer:id,name', 'carrier', 'origin', 'destination'])
            // Customer hanya melihat shipment miliknya, difilter di query (bukan disembunyikan di tampilan).
            ->when($user->isCustomer(), fn ($q) => $q->where('customer_id', $user->id))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('shipment_number', 'like', "%{$v}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$v}%"))))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('current_status', $v))
            ->when($f['delay'] ?? null, fn ($q, $v) => $q->where('delay_severity', $v))
            ->when($f['carrier_id'] ?? null, fn ($q, $v) => $q->where('carrier_id', $v))
            ->latest('id')
            ->paginate($f['per_page'] ?? 15)
            ->withQueryString();

        return ShipmentResource::collection($shipments);
    }

    public function store(ShipmentRequest $request): JsonResponse
    {
        $shipment = $this->service->create(
            $request->safe()->except('items'),
            $request->validated('items'),
            $request->user(),
        );

        return (new ShipmentResource($shipment->fresh(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);

        return (new ShipmentResource($shipment->load(self::RELATIONS)))
            ->additional(['meta' => ['delay_reason' => $this->delay->evaluate($shipment)['reason']]]);
    }

    public function update(ShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        $this->service->update($shipment, $request->safe()->except('items'), $request->validated('items'));

        return new ShipmentResource($shipment->fresh(self::RELATIONS));
    }

    public function destroy(Shipment $shipment): Response
    {
        Gate::authorize('delete', $shipment);

        $shipment->delete(); // soft delete

        return response()->noContent();
    }

    public function status(Request $request, Shipment $shipment): ShipmentResource
    {
        Gate::authorize('changeStatus', $shipment);

        $data = $request->validate([
            'status' => ['required', Rule::enum(ShipmentStatus::class)],
            'location_id' => ['nullable', 'exists:locations,id'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        // Transisi yang tidak valid dilempar service sebagai ValidationException (422).
        $this->service->changeStatus(
            $shipment,
            ShipmentStatus::from($data['status']),
            $request->user(),
            $data['location_id'] ?? null,
            $data['description'] ?? null,
        );

        return new ShipmentResource($shipment->fresh(self::RELATIONS));
    }

    public function eta(Request $request, Shipment $shipment): ShipmentResource
    {
        Gate::authorize('updateEta', $shipment);

        $data = $request->validate([
            'estimated_arrival_at' => ['required', 'date', 'after:' . $shipment->expected_departure_at->format('Y-m-d H:i:s')],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'estimated_arrival_at.after' => 'ETA harus setelah perkiraan berangkat.',
            'reason.required' => 'Alasan perubahan ETA wajib diisi.',
        ]);

        $this->service->updateEta($shipment, $data['estimated_arrival_at'], $data['reason'], $request->user());

        return new ShipmentResource($shipment->fresh(self::RELATIONS));
    }
}