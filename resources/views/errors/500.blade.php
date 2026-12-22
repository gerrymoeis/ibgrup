@extends('layouts.guest')

@section('title', '500 - Terjadi Kesalahan')

@section('content')
<div class="rounded-xl bg-white p-6 shadow text-center">
    <p class="text-5xl font-semibold text-gray-300">500</p>
    <h1 class="mt-3 text-xl font-semibold">Terjadi kesalahan di server</h1>
    <p class="mt-2 text-sm text-gray-500">
        Permintaan Anda gagal diproses. Silakan coba lagi beberapa saat lagi.
        Masalah berulang? Hubungi admin.
    </p>
    <a href="{{ url('/') }}"
       class="mt-5 inline-block rounded bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700">
        Kembali ke Beranda
    </a>
</div>
@endsection
