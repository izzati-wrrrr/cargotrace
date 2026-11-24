@php
    $user = $user ?? null;
    $field = 'mt-1 w-full rounded-lg border border-slate-300 px-3 py-2';
    $isSelf = $user && $user->is(auth()->user());
@endphp

<div class="space-y-4">
    <div>
        <label for="name" class="block text-sm font-medium text-slate-700">Nama</label>
        <input id="name" type="text" name="name" value="{{ old('name', $user?->name) }}" required class="{{ $field }}">
        @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user?->email) }}" required class="{{ $field }}">
        @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="role" class="block text-sm font-medium text-slate-700">Role</label>
        <select id="role" name="role" required class="{{ $field }}">
            @foreach (['admin', 'operator', 'customer'] as $r)
                <option value="{{ $r }}" @selected(old('role', $user?->role ?? 'customer') === $r)>{{ ucfirst($r) }}</option>
            @endforeach
        </select>
        @error('role') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        @if ($isSelf)
            <p class="mt-1 text-xs text-slate-500">Ini akunmu sendiri: role dan status tidak bisa diturunkan.</p>
        @endif
    </div>

    <div>
        <label for="password" class="block text-sm font-medium text-slate-700">
            Password @if ($user) <span class="font-normal text-slate-500">(kosongkan jika tidak diganti)</span> @endif
        </label>
        <input id="password" type="password" name="password" autocomplete="new-password" @required(! $user) class="{{ $field }}">
        <p class="mt-1 text-xs text-slate-500">Minimal 8 karakter.</p>
        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Ulangi password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" @required(! $user) class="{{ $field }}">
    </div>

    <label class="flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user?->is_active ?? true)) class="h-4 w-4 rounded border-slate-300 accent-tide-600">
        Akun aktif
    </label>
</div>