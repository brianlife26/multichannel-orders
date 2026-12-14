<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')｜{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-4">
            <a href="{{ route('storefront.checkout') }}" class="text-lg font-semibold">{{ config('app.name') }} 官網</a>
            <span class="text-xs text-slate-500">作品展示用，付款只走綠界測試環境</span>
        </div>
    </header>
    <main class="mx-auto max-w-4xl px-4 py-8">
        @yield('content')
    </main>
</body>
</html>
