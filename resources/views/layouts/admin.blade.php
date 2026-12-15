@php
    // 選單項目：路由名稱 => [顯示文字, 權限代號]。和 routes/web.php 的後台功能區一一對應，
    // tests/Feature/Permission/AdminMenuTest.php 會檢查選單和角色打得開的路由一致。
    // 這裡只決定「看不看得到」，真正擋人的是路由上的 can middleware。
    $menu = [
        'admin.orders' => ['訂單', 'orders.view'],
        'admin.imports' => ['訂單匯入', 'orders.import'],
        'admin.inventory' => ['庫存', 'inventory.view'],
        'admin.shipments' => ['物流', 'shipments.manage'],
        'admin.payments' => ['金流紀錄', 'payments.view'],
        'admin.notifications' => ['通知紀錄', 'notifications.view'],
        'admin.reports' => ['報表', 'reports.view'],
        'admin.exports' => ['ERP 匯出', 'exports.run'],
    ];
@endphp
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

    <div class="flex">
        <nav class="min-h-[calc(100vh-3rem)] w-48 shrink-0 border-r border-slate-200 bg-white p-3" aria-label="後台選單">
            <ul class="space-y-1 text-sm" data-testid="admin-menu">
                <li>
                    <a href="{{ route('admin.dashboard') }}"
                       @class(['block rounded px-3 py-2', 'bg-sky-100 font-medium text-sky-800' => request()->routeIs('admin.dashboard'), 'hover:bg-slate-100' => ! request()->routeIs('admin.dashboard')])>
                        後台首頁
                    </a>
                </li>
                @foreach ($menu as $routeName => [$label, $permission])
                    @can($permission)
                        <li>
                            <a href="{{ route($routeName) }}"
                               @class(['block rounded px-3 py-2', 'bg-sky-100 font-medium text-sky-800' => request()->routeIs($routeName), 'hover:bg-slate-100' => ! request()->routeIs($routeName)])>
                                {{ $label }}
                            </a>
                        </li>
                    @endcan
                @endforeach
            </ul>
        </nav>

        <main class="flex-1 p-6">
            @include('admin.partials.low-stock-banner')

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
    </div>
</body>
</html>
