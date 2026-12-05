@props(['shipment'])

@php
    $steps = [
        ['CREATED', 'Created'],
        ['BOOKED', 'Booked'],
        ['PICKED_UP', 'Picked up'],
        ['IN_TRANSIT', 'In transit'],
        ['DELIVERED', 'Delivered'],
    ];

    $current = $shipment->current_status->value;
    $cancelled = $current === 'CANCELLED';
    $delivered = $current === 'DELIVERED';
    $currentIndex = array_search($current, array_column($steps, 0), true);

    // Waktu tiap langkah diambil dari tracking event berjenis status (tiap status hanya tercatat sekali).
    $events = $shipment->trackingEvents->keyBy('event_type');

    // Jarak garis lurus asal-tujuan (rumus haversine), hanya perkiraan.
    $o = $shipment->origin;
    $d = $shipment->destination;
    $lat1 = deg2rad((float) $o->latitude);
    $lat2 = deg2rad((float) $d->latitude);
    $dLat = $lat2 - $lat1;
    $dLon = deg2rad((float) $d->longitude - (float) $o->longitude);
    $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
    $km = 6371 * 2 * asin(min(1, sqrt($h)));

    // Hitung mundur ke ETA terbaru.
    $eta = $shipment->estimated_arrival_at ?? $shipment->expected_arrival_at;
    $seconds = $eta->getTimestamp() - now()->getTimestamp();
@endphp

<div class="rounded-xl bg-white p-6 shadow">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="font-display text-xl font-semibold text-harbor-900">
                {{ $o->name }} <span class="text-slate-400">&rarr;</span> {{ $d->name }}
            </p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $o->country_code }} ke {{ $d->country_code }} &middot; jarak garis lurus sekitar {{ number_format($km, 0, ',', '.') }} km
            </p>
        </div>

        <div class="text-right">
            @if ($cancelled)
                <p class="text-sm text-slate-500">Status</p>
                <p class="font-display text-lg font-semibold text-red-600">Dibatalkan</p>
            @elseif ($delivered)
                <p class="text-sm text-slate-500">Tiba pada</p>
                <p class="font-display text-lg font-semibold text-green-600">{{ $shipment->estimated_arrival_at->format('d M Y H:i') }}</p>
            @elseif ($seconds >= 0)
                <p class="text-sm text-slate-500">Estimasi tiba dalam</p>
                <p class="font-display text-lg font-semibold text-harbor-900">{{ \App\Services\DelayService::humanize($seconds) }}</p>
            @else
                <p class="text-sm text-slate-500">ETA terlewat</p>
                <p class="font-display text-lg font-semibold text-orange-600">{{ \App\Services\DelayService::humanize(abs($seconds)) }} lalu</p>
            @endif
        </div>
    </div>

    <ol class="mt-6 flex items-start">
        @foreach ($steps as $i => [$key, $label])
            @php
                $done = $cancelled ? $events->has($key) : ($delivered || $i < $currentIndex);
                $isCurrent = ! $cancelled && ! $delivered && $i === $currentIndex;
                $leftDone = $cancelled ? $events->has($key) : ($delivered || $i <= $currentIndex);
                $rightDone = $cancelled ? $events->has($key) && $events->has($steps[min($i + 1, 4)][0]) : ($delivered || $i < $currentIndex);
            @endphp
            <li class="relative flex flex-1 flex-col items-center text-center">
                @unless ($loop->first)
                    <span class="absolute left-0 right-1/2 top-4 h-0.5 -translate-y-1/2 {{ $leftDone ? 'bg-tide-500' : 'bg-slate-200' }}"></span>
                @endunless
                @unless ($loop->last)
                    <span class="absolute left-1/2 right-0 top-4 h-0.5 -translate-y-1/2 {{ $rightDone ? 'bg-tide-500' : 'bg-slate-200' }}"></span>
                @endunless

                @if ($done)
                    <span class="relative z-10 flex h-8 w-8 items-center justify-center rounded-full bg-tide-500 text-white">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
                    </span>
                @elseif ($isCurrent)
                    <span class="relative z-10 flex h-8 w-8 items-center justify-center rounded-full bg-buoy-500 text-sm font-bold text-harbor-950 ring-4 ring-buoy-100">{{ $i + 1 }}</span>
                @else
                    <span class="relative z-10 flex h-8 w-8 items-center justify-center rounded-full border-2 border-slate-300 bg-white text-sm text-slate-400">{{ $i + 1 }}</span>
                @endif

                <span class="mt-2 text-xs font-semibold {{ $done || $isCurrent ? 'text-slate-800' : 'text-slate-400' }}">{{ $label }}</span>
                <span class="text-[11px] text-slate-500">
                    @if ($events->has($key))
                        {{ $events[$key]->occurred_at->format('d M H:i') }}
                    @endif
                </span>
            </li>
        @endforeach
    </ol>

    @if ($cancelled)
        <p class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">Shipment ini dibatalkan sebelum barang diambil kurir.</p>
    @endif
</div>