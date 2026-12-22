@extends('layouts.guest')

@section('title', 'Tentukan Password Baru')

@section('content')
<div class="rounded-xl bg-white p-6 shadow">
    <h1 class="text-xl font-semibold">Tentukan Password Baru</h1>
    <p class="mt-1 text-sm text-gray-500">
        Semua perangkat lain akan keluar otomatis setelah password diganti.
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

    <form method="POST" action="{{ route('password.reset.store') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="password" class="block text-sm font-medium">Password Baru</label>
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
            <label for="password_confirmation" class="block text-sm font-medium">Ulangi Password Baru</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   autocomplete="new-password">
        </div>

        <button type="submit"
                class="w-full rounded bg-blue-600 p-2 font-medium text-white hover:bg-blue-700">
            Simpan &amp; Masuk
        </button>
    </form>
</div>
@endsection
