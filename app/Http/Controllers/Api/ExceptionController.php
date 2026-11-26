<?php

namespace App\Http\Controllers\Api;

use App\Enums\DelaySeverity;
use App\Enums\ExceptionStatus;
use App\Enums\ExceptionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExceptionResource;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Services\ExceptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExceptionController extends Controller
{
    public function __construct(private ExceptionService $service)
    {
    }

    public function index(Request $request, Shipment $shipment)
    {
        Gate::authorize('view', $shipment);

        $f = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return ExceptionResource::collection(
            $shipment->exceptions()->latest('detected_at')->paginate($f['per_page'] ?? 15)->withQueryString()
        );
    }

    public function store(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('manageExceptions', $shipment);

        $data = $request->validate([
            'type' => ['required', Rule::enum(ExceptionType::class)],
            'severity' => ['required', Rule::in(['LOW', 'MEDIUM', 'HIGH'])],
            'detected_at' => ['required', 'date', 'before_or_equal:now'],
            'details' => ['nullable', 'string', 'max:500'],
        ], [
            'detected_at.before_or_equal' => 'Waktu deteksi tidak boleh di masa depan.',
        ]);

        $exception = $this->service->open($shipment, [
            'type' => ExceptionType::from($data['type']),
            'severity' => DelaySeverity::from($data['severity']),
            'detected_at' => $data['detected_at'],
            'description' => $data['details'] ?? null,
        ], $request->user());

        return (new ExceptionResource($exception->fresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, ShipmentException $exception): ExceptionResource
    {
        Gate::authorize('manageExceptions', $exception->shipment);

        $data = $request->validate([
            'new_status' => ['required', Rule::enum(ExceptionStatus::class)],
            'note' => ['nullable', 'string', 'max:500', 'required_if:new_status,RESOLVED'],
        ], [
            'note.required_if' => 'Catatan penyelesaian wajib diisi saat exception diselesaikan.',
        ]);

        $updated = $this->service->updateStatus(
            $exception,
            ExceptionStatus::from($data['new_status']),
            $data['note'] ?? null,
            $request->user(),
        );

        return new ExceptionResource($updated->fresh());
    }
}