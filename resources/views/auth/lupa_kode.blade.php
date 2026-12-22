@extends('layouts.guest')

@section('title', 'Masukkan Kode')

@section('content')
<div class="rounded-xl bg-white p-6 shadow">
    <h1 class="text-xl font-semibold">Masukkan Kode Verifikasi</h1>
    <p class="mt-1 text-sm text-gray-500">
        Kode sudah dikirim ke <span class="font-medium text-gray-700">{{ $nomor }}</span>.
        Kode terdiri dari 6 digit dan berlaku {{ (int) config('member.recovery.code_ttl_minutes') }} menit.
    </p>

    @if (session('sukses'))
        <div class="mt-4 rounded bg-green-50 p-3 text-sm text-green-700">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="mt-4 rounded bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesanError)
                    <li>{{ $pesanError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('password.kode.store') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="kode" class="block text-sm font-medium">Kode Verifikasi</label>
            <input id="kode" name="kode" type="text" inputmode="numeric" maxlength="6"
                   autocomplete="one-time-code" required
                   class="mt-1 w-full rounded border border-gray-300 p-2 tracking-widest"
                   placeholder="6 digit kode">
            @error('kode')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit"
                class="w-full rounded bg-blue-600 p-2 font-medium text-white hover:bg-blue-700">
            Lanjutkan
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-gray-500">
        <a href="{{ route('password.request') }}" class="text-blue-600 hover:underline">
            Kirim ulang / ganti nomor HP
        </a>
    </p>
</div>
@endsection
