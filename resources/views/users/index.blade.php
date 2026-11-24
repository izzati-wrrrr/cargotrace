@php
    $field = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';
    $roleClass = ['admin' => 'bg-purple-50 text-purple-700', 'operator' => 'bg-blue-50 text-blue-700', 'customer' => 'bg-slate-100 text-slate-600'];
@endphp

<x-layouts.app title="Users">
    <div class="rounded-xl bg-white p-6 shadow">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau email..." class="w-64 {{ $field }}">
                <select name="role" aria-label="Filter role" class="{{ $field }}">
                    <option value="">Semua role</option>
                    @foreach (['admin', 'operator', 'customer'] as $r)
                        <option value="{{ $r }}" @selected(request('role') === $r)>{{ ucfirst($r) }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="Filter status" class="{{ $field }}">
                    <option value="">Semua status</option>
                    <option value="active" @selected(request('status') === 'active')>Aktif</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
                </select>
                <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Filter</button>
            </form>

            <a href="{{ route('users.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">+ Tambah User</a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-500">
                    <tr class="border-b border-slate-200">
                        <th class="py-2 pr-4 font-medium">Nama</th>
                        <th class="py-2 pr-4 font-medium">Email</th>
                        <th class="py-2 pr-4 font-medium">Role</th>
                        <th class="py-2 pr-4 font-medium">Status</th>
                        <th class="py-2 pr-4 font-medium">Shipments</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="py-3 pr-4 font-medium">
                                {{ $u->name }}
                                @if ($u->is(auth()->user())) <span class="text-xs font-normal text-slate-400">(kamu)</span> @endif
                            </td>
                            <td class="py-3 pr-4 text-slate-600">{{ $u->email }}</td>
                            <td class="py-3 pr-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize {{ $roleClass[$u->role] ?? 'bg-slate-100 text-slate-600' }}">{{ $u->role }}</span>
                            </td>
                            <td class="py-3 pr-4">
                                @if ($u->is_active)
                                    <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">AKTIF</span>
                                @else
                                    <span class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-600">NONAKTIF</span>
                                @endif
                            </td>
                            <td class="py-3 pr-4">{{ $u->role === 'customer' ? $u->shipments_count : '-' }}</td>
                            <td class="py-3 text-right">
                                <a href="{{ route('users.edit', $u) }}" class="font-medium text-blue-600 hover:underline">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500">Belum ada user yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $users->links() }}</div>
    </div>
</x-layouts.app>