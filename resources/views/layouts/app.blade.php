@php($user = auth()->user())
@php($inisial = strtoupper(mb_substr((string) $user->nama, 0, 1)))

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'ibgrup'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100">
    <div class="flex min-h-screen">
        <aside class="w-64 shrink-0 bg-white shadow">
            <div class="flex items-center gap-3 border-b p-4">
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-600 font-semibold text-white">
                    {{ $inisial }}
                </span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium">{{ $user->nama }}</p>
                    <p class="truncate text-xs text-gray-500">{{ $user->username }}</p>
                </div>
            </div>

            <nav class="p-4">
                <ul class="space-y-1">
                    <li>
                        <a href="{{ route('dashboard') }}"
                           class="block rounded px-3 py-2 text-sm {{ request()->routeIs('dashboard') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-100' }}">
                            Dashboard
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('profil.show') }}"
                           class="block rounded px-3 py-2 text-sm {{ request()->routeIs('profil.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-100' }}">
                            Profil
                        </a>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="w-full rounded px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50">
                                Keluar
                            </button>
                        </form>
                    </li>
                </ul>
            </nav>
        </aside>

        <main class="flex-1 p-8">
            @if (session('sukses'))
                <div class="mb-4 rounded bg-green-50 p-3 text-sm text-green-700">
                    {{ session('sukses') }}
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
