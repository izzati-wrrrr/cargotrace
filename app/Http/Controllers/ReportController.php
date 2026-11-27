<?php

namespace App\Http\Controllers;

use App\Enums\DelaySeverity;
use App\Enums\ShipmentStatus;
use App\Models\Carrier;
use App\Models\Shipment;
use App\Services\ExchangeRateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ExchangeRateService $rates)
    {
    }

    public function index(Request $request)
    {
        $this->rates->ensureFresh();

        $base = $this->filtered($request);
        $target = $request->user()?->currency_code ?: 'IDR'; 

        // Satu query untuk semua angka ringkasan.
        $row = (clone $base)->selectRaw("
            COUNT(*) as total,
            COALESCE(SUM(current_status = 'DELIVERED'), 0) as delivered,
            COALESCE(SUM(delay_severity <> 'NONE' AND current_status <> 'CANCELLED'), 0) as late,
            COALESCE(SUM(current_status = 'DELIVERED' AND delay_severity = 'NONE'), 0) as on_time
        ")->first();

        // Total biaya dijumlah per mata uang di database, lalu tiap total dikonversi.
        $byCurrency = (clone $base)
            ->whereNotNull('freight_amount')
            ->whereNotNull('currency_code')
            ->selectRaw('currency_code, SUM(freight_amount) as total')
            ->groupBy('currency_code')
            ->get();

        $totalCost = 0.0;
        $missingRates = 0;
        foreach ($byCurrency as $group) {
            $converted = $this->rates->convert((float) $group->total, $group->currency_code, $target);
            $converted === null ? $missingRates++ : $totalCost += $converted;
        }

        $delivered = (int) $row->delivered;

        $summary = [
            'total' => (int) $row->total,
            'delivered' => $delivered,
            'late' => (int) $row->late,
            'on_time_rate' => $delivered ? round($row->on_time / $delivered * 100, 1) : null,
            'total_cost' => $totalCost,
            'missing_rates' => $missingRates,
        ];

        $shipments = (clone $base)
            ->with(['customer:id,name', 'carrier:id,name', 'origin:id,name,country_code', 'destination:id,name,country_code'])
            ->latest('shipments.id')
            ->paginate(15)
            ->withQueryString();

        return view('reports.index', [
            'shipments' => $shipments,
            'summary' => $summary,
            'target' => $target,
            'rates' => $this->rates,
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
            'statuses' => ShipmentStatus::cases(),
            'delays' => DelaySeverity::cases(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->rates->ensureFresh();

        $base = $this->filtered($request);
        $target = $request->user()?->currency_code ?: 'IDR';
        $filename = 'cargotrace-shipments-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($base, $target) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8 dengan benar

            // Parameter escape dikosongkan eksplisit (PHP 8.4 tidak menyarankan memakai nilai bawaan).
            $line = fn (array $cells) => fputcsv($out, $cells, ',', '"', '');

            $line([
                'Shipment No', 'Created At', 'Customer', 'Carrier',
                'Origin', 'Origin Country', 'Destination', 'Destination Country',
                'Cargo Type', 'Weight (kg)', 'Volume (CBM)',
                'Freight Amount', 'Freight Currency', 'Freight in ' . $target,
                'Status', 'Delay', 'Expected Departure', 'Expected Arrival', 'ETA / Actual Arrival',
            ]);

            // Dibaca per 500 baris supaya hemat memori walaupun datanya banyak.
            $base->with(['customer:id,name', 'carrier:id,name', 'origin:id,name,country_code', 'destination:id,name,country_code'])
                ->chunkById(500, function ($chunk) use ($line, $target) {
                    foreach ($chunk as $s) {
                        $converted = $s->freight_amount !== null && $s->currency_code
                            ? $this->rates->convert((float) $s->freight_amount, $s->currency_code, $target)
                            : null;

                        $line([
                            $s->shipment_number,
                            $s->created_at?->format('Y-m-d H:i'),
                            $this->safe($s->customer->name),
                            $this->safe($s->carrier->name),
                            $this->safe($s->origin->name),
                            $s->origin->country_code,
                            $this->safe($s->destination->name),
                            $s->destination->country_code,
                            $this->safe($s->cargo_type),
                            $s->weight_kg,
                            $s->volume_cbm,
                            $s->freight_amount,
                            $s->currency_code,
                            $converted === null ? '' : round($converted, 2),
                            $s->current_status->value,
                            $s->delay_severity->value,
                            $s->expected_departure_at?->format('Y-m-d H:i'),
                            $s->expected_arrival_at?->format('Y-m-d H:i'),
                            $s->estimated_arrival_at?->format('Y-m-d H:i'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request): Builder
    {
        $f = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', Rule::enum(ShipmentStatus::class)],
            'delay' => ['nullable', Rule::enum(DelaySeverity::class)],
            'carrier_id' => ['nullable', 'integer', 'exists:carriers,id'],
        ]);

        return Shipment::query()
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('shipments.created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('shipments.created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('current_status', $v))
            ->when($f['delay'] ?? null, fn ($q, $v) => $q->where('delay_severity', $v))
            ->when($f['carrier_id'] ?? null, fn ($q, $v) => $q->where('carrier_id', $v));
    }

    /** Mencegah CSV injection: sel yang diawali = + - @ dibaca Excel sebagai rumus. */
    private function safe(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }
}