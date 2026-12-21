@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<h1 class="text-2xl font-semibold">Halo, {{ $user->nama }}</h1>
<p class="mt-1 text-sm text-gray-500">Selamat datang di akun member ibgrup.</p>

<div class="mt-6 max-w-xl rounded-xl bg-white p-6 shadow">
    <h2 class="text-lg font-medium">Informasi Akun</h2>

    <dl class="mt-4 space-y-3 text-sm">
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500">Nama</dt>
            <dd class="font-medium">{{ $user->nama }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500">Username</dt>
            <dd class="font-medium">{{ $user->username }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500">Nomor HP</dt>
            <dd class="font-medium">{{ $user->phone }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500">Status verifikasi</dt>
            <dd class="font-medium text-green-700">Terverifikasi</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500">Member sejak</dt>
            <dd class="font-medium">{{ $user->created_at->isoFormat('D MMMM Y') }}</dd>
        </div>
    </dl>
</div>
@endsection
