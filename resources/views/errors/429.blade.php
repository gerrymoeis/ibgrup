@extends('layouts.guest')

@section('title', '429 - Terlalu Banyak Permintaan')

@section('content')
<div class="rounded-xl bg-white p-6 shadow text-center">
    <p class="text-5xl font-semibold text-gray-300">429</p>
    <h1 class="mt-3 text-xl font-semibold">Terlalu banyak permintaan</h1>
    <p class="mt-2 text-sm text-gray-500">
        Anda terlalu sering mengirim permintaan. Tunggu beberapa saat lalu coba lagi.
    </p>
    <a href="{{ url('/') }}"
       class="mt-5 inline-block rounded bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700">
        Kembali ke Beranda
    </a>
</div>
@endsection
