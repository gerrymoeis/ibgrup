@extends('layouts.guest')

@section('title', 'Daftar Member')

@section('content')
<div class="rounded-xl bg-white p-6 shadow">
    <h1 class="text-xl font-semibold">Daftar Member</h1>
    <p class="mt-1 text-sm text-gray-500">
        Satu akun berlaku untuk seluruh cabang. Verifikasi nomor HP wajib.
    </p>

    @if ($errors->any())
        <div class="mt-4 rounded bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('register.store') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="nama" class="block text-sm font-medium">Nama Lengkap</label>
            <input id="nama" name="nama" type="text" value="{{ old('nama') }}" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   autocomplete="name">
            @error('nama')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="phone" class="block text-sm font-medium">Nomor HP (WhatsApp)</label>
            <input id="phone" name="phone" type="tel" inputmode="numeric" value="{{ old('phone') }}" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   placeholder="081234567890"
                   autocomplete="tel">
            <p class="mt-1 text-xs text-gray-500">
                Gunakan nomor WhatsApp aktif. Format: 081234567890 (boleh +62812…).
                Kode verifikasi dikirim ke nomor ini.
            </p>
            @error('phone')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium">Password</label>
            <input id="password" name="password" type="password" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   placeholder="min. 8 karakter, huruf + angka"
                   autocomplete="new-password">
            <p class="mt-1 text-xs text-gray-500">Minimal 8 karakter, kombinasi huruf &amp; angka.</p>
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="block text-sm font-medium">Ulangi Password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required
                   class="mt-1 w-full rounded border border-gray-300 p-2">
        </div>

        <div class="flex items-start gap-2">
            <input id="setuju" name="setuju" type="checkbox" value="1" required class="mt-1">
            <label for="setuju" class="text-sm text-gray-600">
                Saya menyetujui syarat &amp; ketentuan keanggotaan ibgrup.
            </label>
        </div>
        @error('setuju')
            <p class="text-sm text-red-600">{{ $message }}</p>
        @enderror

        <button type="submit"
                class="w-full rounded bg-blue-600 p-2 font-medium text-white hover:bg-blue-700">
            Daftar
        </button>
    </form>
</div>
@endsection
