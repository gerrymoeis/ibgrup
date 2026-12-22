@extends('layouts.guest')

@section('title', '419 - Sesi Kedaluwarsa')

@section('content')
<div class="rounded-xl bg-white p-6 shadow text-center">
    <p class="text-5xl font-semibold text-gray-300">419</p>
    <h1 class="mt-3 text-xl font-semibold">Sesi Anda kedaluwarsa</h1>
    <p class="mt-2 text-sm text-gray-500">
        Halaman ini sudah terlalu lama terbuka. Muat ulang halaman dan coba lagi.
    </p>
    <a href="javascript:location.reload()"
       class="mt-5 inline-block rounded bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700">
        Muat Ulang
    </a>
</div>
@endsection
