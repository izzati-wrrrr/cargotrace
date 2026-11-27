@php
    $field = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';

    // Biaya dalam mata uang tampilan pengguna; "-" jika tidak ada biaya atau kursnya belum tersedia.
    $costText = function ($shipment) use ($rates, $target) {
        if ($shipment->freight_amount === null || ! $shipment->currency_code) {
            return '-';
        }

        $converted = $rates->convert((float) $shipment->freight_amount, $shipment->currency_code, $target);

        return $converted === null ? '-' : $rates->format($converted, $target);
    };
@endphp

<x-layouts.app title="Reports">
    <div class="space-y-5">

        {{-- Ringkasan sesuai filter --}}
        <section class="grid grid-cols-2 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70 lg:grid-cols-5">
            <div class="border-b border-r border-slate-100 p-5 lg:border-b-0">
                <p class="text-sm text-slate-500">Shipments</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-harbor-900">{{ $summary['total'] }}</p>
            </div>
            <div class="border-b border-slate-100 p-5 lg:border-b-0 lg:border-r">
                <p class="text-sm text-slate-500">Sudah tiba</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-harbor-900">{{ $summary['delivered'] }}</p>
            </div>
            <div class="border-b border-r border-slate-100 p-5 lg:border-b-0">
                <p class="text-sm text-slate-500">Terlambat</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums {{ $summary['late'] ? 'text-orange-600' : 'text-harbor-900' }}">{{ $summary['late'] }}</p>
            </div>
            <div class="border-b border-slate-100 p-5 lg:border-b-0 lg:border-r">
                <p class="text-sm text-slate-500">On-time rate</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-harbor-900">{{ $summary['on_time_rate'] !== null ? $summary['on_time_rate'].'%' : '-' }}</p>
            </div>
            <div class="col-span-2 p-5 lg:col-span-1">
                <p class="text-sm text-slate-500">Total biaya ({{ $target }})</p>
                <p class="mt-1 font-display text-2xl font-semibold text-harbor-900">{{ $rates->format($summary['total_cost'], $target) }}</p>
                @if ($summary['missing_rates'])
                    <p class="mt-1 text-xs text-amber-700">{{ $summary['missing_rates'] }} mata uang belum punya kurs, tidak ikut dijumlah.</p>
                @endif
            </div>
        </section>

        <div class="rounded-xl bg-white p-6 shadow">
            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
                <div>
                    <label for="from" class="block text-xs text-slate-500">Dibuat dari</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="to" class="block text-xs text-slate-500">Sampai</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="status" class="block text-xs text-slate-500">Status</label>
                    <select id="status" name="status" class="{{ $field }}">
                        <option value="">Semua</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ str_replace('_', ' ', $st->value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="delay" class="block text-xs text-slate-500">Delay</label>
                    <select id="delay" name="delay" class="{{ $field }}">
                        <option value="">Semua</option>
                        @foreach ($delays as $d)
                            <option value="{{ $d->value }}" @selected(request('delay') === $d->value)>{{ $d->value === 'NONE' ? 'ON TIME' : $d->value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="carrier_id" class="block text-xs text-slate-500">Carrier</label>
                    <select id="carrier_id" name="carrier_id" class="{{ $field }}">
                        <option value="">Semua</option>
                        @foreach ($carriers as $c)
                            <option value="{{ $c->id }}" @selected((string) request('carrier_id') === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Filter</button>
                <a href="{{ route('reports.index') }}" class="py-2 text-sm text-blue-600 hover:underline">Atur ulang</a>

                <a href="{{ route('reports.export', request()->query()) }}"
                   class="ml-auto rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Export CSV</a>
            </form>
            @if ($errors->any())
                <p class="mb-3 text-sm text-red-600">{{ $errors->first() }}</p>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-slate-500">
                        <tr class="border-b border-slate-200">
                            <th class="py-2 pr-4 font-medium">No. Shipment</th>
                            <th class="py-2 pr-4 font-medium">Dibuat</th>
                            <th class="py-2 pr-4 font-medium">Customer</th>
                            <th class="py-2 pr-4 font-medium">Carrier</th>
                            <th class="py-2 pr-4 font-medium">Rute</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2 pr-4 font-medium">Delay</th>
                            <th class="py-2 pr-4 font-medium">Biaya asli</th>
                            <th class="py-2 font-medium">Biaya ({{ $target }})</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($shipments as $s)
                            <tr class="hover:bg-slate-50">
                                <td class="py-3 pr-4 font-medium">
                                    <a href="{{ route('shipments.show', $s) }}" class="text-blue-600 hover:underline">{{ $s->shipment_number }}</a>
                                </td>
                                <td class="whitespace-nowrap py-3 pr-4">{{ $s->created_at->format('d M Y') }}</td>
                                <td class="py-3 pr-4">{{ $s->customer->name }}</td>
                                <td class="py-3 pr-4">{{ $s->carrier->name }}</td>
                                <td class="py-3 pr-4">{{ $s->origin->country_code }} &rarr; {{ $s->destination->country_code }}</td>
                                <td class="py-3 pr-4"><x-status-badge :status="$s->current_status" /></td>
                                <td class="py-3 pr-4"><x-status-badge :status="$s->delay_severity" /></td>
                                <td class="whitespace-nowrap py-3 pr-4">{{ $s->freight_amount !== null ? $rates->format((float) $s->freight_amount, $s->currency_code) : '-' }}</td>
                                <td class="whitespace-nowrap py-3">{{ $costText($s) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-8 text-center text-slate-500">Belum ada shipment yang cocok dengan filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $shipments->links() }}</div>
        </div>
    </div>
</x-layouts.app>