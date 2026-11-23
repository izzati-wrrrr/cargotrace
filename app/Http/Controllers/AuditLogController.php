<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'entity' => ['nullable', 'string', 'max:50'],
            'action' => ['nullable', 'in:created,updated,deleted'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $logs = AuditLog::query()
            ->with('user:id,name,role')
            ->when($filters['entity'] ?? null, fn ($q, $v) => $q->where('entity_type', $v))
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // Satu query untuk nomor semua shipment yang muncul di halaman ini.
        $shipmentIds = $logs->getCollection()->where('entity_type', 'Shipment')->pluck('entity_id')->unique();
        $shipments = Shipment::withTrashed()->whereIn('id', $shipmentIds)->get(['id', 'shipment_number', 'deleted_at'])->keyBy('id');

        return view('audit.index', [
            'logs' => $logs,
            'shipments' => $shipments,
            'entities' => AuditLog::query()->select('entity_type')->distinct()->orderBy('entity_type')->pluck('entity_type'),
            'users' => User::whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id')->distinct())
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }
}