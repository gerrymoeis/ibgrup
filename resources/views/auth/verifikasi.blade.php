@extends('layouts.guest')

@section('title', 'Verifikasi Nomor HP')

@section('content')
<div class="rounded-xl bg-white p-6 shadow">
    <h1 class="text-xl font-semibold">Verifikasi Nomor HP</h1>
    <p class="mt-1 text-sm text-gray-500">
        Kode verifikasi sudah dikirim ke <span class="font-medium text-gray-700">{{ $nomor }}</span>.
        Kode terdiri dari 6 digit dan berlaku {{ (int) config('member.verification.phone_otp_ttl_minutes') }} menit.
    </p>

    @if ($pesan)
        <div class="mt-4 rounded bg-yellow-50 p-3 text-sm text-yellow-700">{{ $pesan }}</div>
    @endif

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

    <form method="POST" action="{{ route('verifikasi.proses') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="kode" class="block text-sm font-medium">Masukkan Kode Verifikasi</label>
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
            Verifikasi
        </button>
    </form>

    <form method="POST" action="{{ route('verifikasi.kirim') }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="text-sm text-blue-600 hover:underline">
            Kirim ulang kode
        </button>
    </form>

    {{-- Alur user-initiated (arahan §3.2): user buka chat WA lalu mengirim
         pesan -> webhook memicu pengiriman OTP. Tampil hanya bila nomor
         bisnis dikonfigurasi. --}}
    @if ($waLink)
        <a href="{{ $waLink }}" target="_blank" rel="noopener"
           class="mt-3 block rounded bg-green-600 p-2 text-center font-medium text-white hover:bg-green-700">
            Kirim permintaan kode via WhatsApp
        </a>
    @endif
</div>
@endsection
