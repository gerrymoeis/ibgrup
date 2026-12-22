@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
<div class="rounded-xl bg-white p-6 shadow">
    <h1 class="text-xl font-semibold">Masuk</h1>
    <p class="mt-1 text-sm text-gray-500">
        Masukkan nomor HP terdaftar Anda.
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

    <form method="POST" action="{{ route('login.store') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="phone" class="block text-sm font-medium">Nomor HP</label>
            <input id="phone" name="phone" type="tel" inputmode="numeric" value="{{ old('phone') }}" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   placeholder="081234567890"
                   autocomplete="tel">
            <p class="mt-1 text-xs text-gray-500">Contoh: 081234567890 (boleh format +62812…)</p>
            @error('phone')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium">Password</label>
            <input id="password" name="password" type="password" required
                   class="mt-1 w-full rounded border border-gray-300 p-2"
                   autocomplete="current-password">
            <p class="mt-1 text-right text-xs">
                <a href="{{ route('password.request') }}" class="text-blue-600 hover:underline">
                    Lupa password?
                </a>
            </p>
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit"
                class="w-full rounded bg-blue-600 p-2 font-medium text-white hover:bg-blue-700">
            Masuk
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-gray-500">
        Belum punya akun?
        <a href="{{ route('register') }}" class="text-blue-600 hover:underline">Daftar</a>
    </p>
</div>
@endsection
