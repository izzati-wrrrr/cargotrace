@php
    // Nilai dipotong supaya tabel tetap rapi; semuanya di-escape oleh Blade.
    $fmt = fn ($v) => $v === null ? '(kosong)' : \Illuminate\Support\Str::limit(is_scalar($v) ? (string) $v : json_encode($v), 60);
    $actionClass = ['created' => 'bg-green-50 text-green-700', 'updated' => 'bg-blue-50 text-blue-700', 'deleted' => 'bg-red-50 text-red-700'];
    $actionLabel = ['created' => 'DIBUAT', 'updated' => 'DIUBAH', 'deleted' => 'DIHAPUS'];
    $field = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';
@endphp

<x-layouts.app title="Audit Log">
    <div class="rounded-xl bg-white p-6 shadow">
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
            <div>
                <label for="entity" class="block text-xs text-slate-500">Objek</label>
                <select id="entity" name="entity" class="{{ $field }}">
                    <option value="">Semua</option>
                    @foreach ($entities as $e)
                        <option value="{{ $e }}" @selected(request('entity') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="action" class="block text-xs text-slate-500">Aksi</label>
                <select id="action" name="action" class="{{ $field }}">
                    <option value="">Semua</option>
                    @foreach ($actionLabel as $key => $label)
                        <option value="{{ $key }}" @selected(request('action') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="user_id" class="block text-xs text-slate-500">Pengguna</label>
                <select id="user_id" name="user_id" class="{{ $field }}">
                    <option value="">Semua</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="from" class="block text-xs text-slate-500">Dari tanggal</label>
                <input id="from" type="date" name="from" value="{{ request('from') }}" class="{{ $field }}">
            </div>
            <div>
                <label for="to" class="block text-xs text-slate-500">Sampai tanggal</label>
                <input id="to" type="date" name="to" value="{{ request('to') }}" class="{{ $field }}">
            </div>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Filter</button>
            <a href="{{ route('audit.index') }}" class="py-2 text-sm text-blue-600 hover:underline">Atur ulang</a>
        </form>
        @error('to') <p class="mb-3 text-sm text-red-600">{{ $message }}</p> @enderror

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-500">
                    <tr class="border-b border-slate-200">
                        <th class="py-2 pr-4 font-medium">Waktu</th>
                        <th class="py-2 pr-4 font-medium">Pengguna</th>
                        <th class="py-2 pr-4 font-medium">Aksi</th>
                        <th class="py-2 pr-4 font-medium">Objek</th>
                        <th class="py-2 font-medium">Perubahan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap py-3 pr-4">{{ $log->created_at->format('d M Y H:i:s') }}</td>
                            <td class="py-3 pr-4">
                                @if ($log->user)
                                    {{ $log->user->name }}
                                    <span class="block text-xs capitalize text-slate-500">{{ $log->user->role }}</span>
                                @else
                                    <span class="text-slate-400">Sistem / tamu</span>
                                @endif
                            </td>
                            <td class="py-3 pr-4">
                                <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $actionClass[$log->action] ?? 'bg-slate-100 text-slate-600' }}">
                                    {{ $actionLabel[$log->action] ?? strtoupper($log->action) }}
                                </span>
                            </td>
                            <td class="py-3 pr-4">
                                <span class="font-medium">{{ $log->entity_type }}</span>
                                @if ($log->entity_type === 'Shipment' && ($ship = $shipments->get($log->entity_id)))
                                    @if ($ship->deleted_at)
                                        <span class="block text-xs text-slate-500">{{ $ship->shipment_number }} (dihapus)</span>
                                    @else
                                        <a href="{{ route('shipments.show', $ship->id) }}" class="block text-xs text-blue-600 hover:underline">{{ $ship->shipment_number }}</a>
                                    @endif
                                @else
                                    <span class="block text-xs text-slate-500">#{{ $log->entity_id }}</span>
                                @endif
                            </td>
                            <td class="py-3">
                                @if ($log->action === 'updated')
                                    <ul class="space-y-0.5 text-xs">
                                        @foreach (($log->new_values ?? []) as $key => $value)
                                            <li>
                                                <span class="font-medium">{{ $key }}</span>:
                                                <span class="text-slate-500">{{ $fmt($log->old_values[$key] ?? null) }}</span>
                                                &rarr; {{ $fmt($value) }}
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    @php($data = $log->action === 'created' ? $log->new_values : $log->old_values)
                                    <details class="text-xs">
                                        <summary class="cursor-pointer text-slate-600">{{ count($data ?? []) }} kolom</summary>
                                        <ul class="mt-1 space-y-0.5">
                                            @foreach (($data ?? []) as $key => $value)
                                                <li><span class="font-medium">{{ $key }}</span>: {{ $fmt($value) }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-slate-500">Belum ada catatan yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $logs->links() }}</div>
    </div>
</x-layouts.app>