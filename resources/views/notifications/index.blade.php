@php
    $dot = ['info' => 'bg-blue-500', 'success' => 'bg-green-500', 'warning' => 'bg-amber-500', 'danger' => 'bg-red-500'];
@endphp

<x-layouts.app title="Notifikasi">
    <div class="max-w-3xl rounded-xl bg-white p-6 shadow">
        <div class="mb-4 flex items-center justify-between">
            <p class="text-sm text-slate-500">Klik notifikasi untuk membuka shipment-nya.</p>
            @if (auth()->user()->unreadNotifications()->count() > 0)
                <form method="POST" action="{{ route('notifications.readAll') }}">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-blue-600 hover:underline">Tandai semua dibaca</button>
                </form>
            @endif
        </div>

        <ul class="divide-y divide-slate-100">
            @forelse ($notifications as $n)
                <li>
                    <a href="{{ route('notifications.open', $n->id) }}" class="flex gap-3 py-3 hover:bg-slate-50">
                        <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $dot[$n->data['level'] ?? 'info'] ?? 'bg-blue-500' }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm {{ $n->read_at ? 'text-slate-600' : 'font-semibold text-slate-900' }}">{{ $n->data['title'] ?? 'Notifikasi' }}</span>
                            <span class="block text-sm text-slate-600">{{ $n->data['message'] ?? '' }}</span>
                            <span class="block text-xs text-slate-400">{{ $n->created_at->locale('id')->diffForHumans() }}</span>
                        </span>
                        @unless ($n->read_at)
                            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-tide-500" title="Belum dibaca"></span>
                        @endunless
                    </a>
                </li>
            @empty
                <li class="py-10 text-center text-sm text-slate-500">Belum ada notifikasi.</li>
            @endforelse
        </ul>

        <div class="mt-4">{{ $notifications->links() }}</div>
    </div>
</x-layouts.app>