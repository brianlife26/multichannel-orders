<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $placeholder ?? '後台首頁')｜{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased">
    <header class="flex items-center justify-between bg-slate-800 px-6 py-3 text-white">
        <a href="{{ route('admin.dashboard') }}" class="font-semibold">多通路訂單後台</a>

        <div class="flex items-center gap-4 text-sm">
            <span data-testid="current-user">{{ auth()->user()->name }}（{{ auth()->user()->role?->label ?? '未指派角色' }}）</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded bg-slate-600 px-3 py-1 hover:bg-slate-500">登出</button>
            </form>
        </div>
    </header>

    <main class="p-6">
        @hasSection('content')
            @yield('content')
        @elseif (isset($placeholder))
            <h1 class="text-lg font-semibold">{{ $placeholder }}</h1>
            <p class="mt-2 text-slate-600">此功能在後續里程碑完成。</p>
        @else
            <h1 class="text-lg font-semibold">後台首頁</h1>
            <p class="mt-2 text-slate-600">歡迎，{{ auth()->user()->name }}。</p>
        @endif
    </main>
</body>
</html>
