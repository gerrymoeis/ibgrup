@extends('layouts.app')

@section('title', 'Profil')

@section('content')
<h1 class="text-2xl font-semibold">Profil Saya</h1>

<div class="mt-6 grid max-w-3xl gap-6 md:grid-cols-2">
    {{-- Data & pengaturan akun --}}
    <div class="rounded-xl bg-white p-6 shadow">
        <h2 class="text-lg font-medium">Data Akun</h2>

        @if ($errors->any())
            <div class="mt-4 rounded bg-red-50 p-3 text-sm text-red-700">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)
                        <li>{{ $pesan }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('profil.update') }}" class="mt-4 space-y-4">
            @csrf
            @method('PATCH')

            <div>
                <label for="nama" class="block text-sm font-medium">Nama Lengkap</label>
                <input id="nama" name="nama" type="text" value="{{ old('nama', $user->nama) }}" required
                       class="mt-1 w-full rounded border border-gray-300 p-2">
                @error('nama')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="username" class="block text-sm font-medium">Username</label>
                <input id="username" name="username" type="text" value="{{ old('username', $user->username) }}" required
                       class="mt-1 w-full rounded border border-gray-300 p-2">
                <p class="mt-1 text-xs text-gray-500">Bisa diubah 1x setiap 30 hari.</p>
                @error('username')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="alamat" class="block text-sm font-medium">Alamat</label>
                <textarea id="alamat" name="alamat" rows="3"
                          class="mt-1 w-full rounded border border-gray-300 p-2"
                          placeholder="Alamat rumah (opsional)">{{ old('alamat', $user->profil?->alamat) }}</textarea>
                @error('alamat')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <span class="block text-sm font-medium">Nomor HP</span>
                <p class="mt-1 rounded bg-gray-100 p-2 text-sm text-gray-600">{{ $user->phone }}</p>
                <p class="mt-1 text-xs text-gray-500">Tidak bisa diubah sendiri - hubungi admin.</p>
            </div>

            <button type="submit"
                    class="w-full rounded bg-blue-600 p-2 font-medium text-white hover:bg-blue-700">
                Simpan Perubahan
            </button>
        </form>
    </div>

    {{-- Ganti password --}}
    <div class="rounded-xl bg-white p-6 shadow">
        <h2 class="text-lg font-medium">Ganti Password</h2>
        <p class="mt-1 text-xs text-gray-500">Perangkat lain akan keluar otomatis.</p>

        <form method="POST" action="{{ route('profil.password') }}" class="mt-4 space-y-4">
            @csrf
            @method('PATCH')

            <div>
                <label for="password_lama" class="block text-sm font-medium">Password Lama</label>
                <input id="password_lama" name="password_lama" type="password" required
                       class="mt-1 w-full rounded border border-gray-300 p-2">
                @error('password_lama')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">Password Baru</label>
                <input id="password" name="password" type="password" required
                       class="mt-1 w-full rounded border border-gray-300 p-2"
                       placeholder="min. 8 karakter, huruf + angka">
                @error('password')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium">Ulangi Password Baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       class="mt-1 w-full rounded border border-gray-300 p-2">
            </div>

            <button type="submit"
                    class="w-full rounded bg-gray-900 p-2 font-medium text-white hover:bg-gray-700">
                Ganti Password
            </button>
        </form>
    </div>
</div>
@endsection
