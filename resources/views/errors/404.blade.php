@extends('layouts.guest')

@section('title', '404 - Halaman Tidak Ditemukan')

@section('content')
<div class="rounded-xl bg-white p-6 shadow text-center">
    <p class="text-5xl font-semibold text-gray-300">404</p>
    <h1 class="mt-3 text-xl font-semibold">Halaman tidak ditemukan</h1>
    <p class="mt-2 text-sm text-gray-500">
        Halaman yang Anda buka tidak tersedia atau sudah dipindahkan.
    </p>
    <a href="{{ url('/') }}"
       class="mt-5 inline-block rounded bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700">
        Kembali ke Beranda
    </a>
</div>
@endsection
