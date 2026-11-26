<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrackingEventRequest;
use App\Http\Resources\TrackingEventResource;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TrackingController extends Controller
{
    public function __construct(private ShipmentService $service)
    {
    }

    public function index(Request $request, Shipment $shipment)
    {
        Gate::authorize('view', $shipment);

        $f = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return TrackingEventResource::collection(
            $shipment->trackingEvents()->with('location')->paginate($f['per_page'] ?? 50)->withQueryString()
        );
    }

    public function store(TrackingEventRequest $request, Shipment $shipment): JsonResponse
    {
        $event = $this->service->addEvent($shipment, $request->validated(), $request->user());

        return (new TrackingEventResource($event->load('location')))->response()->setStatusCode(201);
    }
}