@extends('storefront.layout')

@section('title', '前往選擇取貨門市')

@section('content')
    {{-- 綠界要求整頁跳轉，不可放在 iframe 裡，也不要另開視窗。 --}}
    <form id="ecpay-map-form" method="POST" action="{{ $action }}" class="space-y-4 text-center">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach

        <p class="text-slate-600">正在前往綠界測試環境的門市地圖……</p>
        <button type="submit" class="rounded-md bg-slate-800 px-4 py-2 text-white hover:bg-slate-700">
            沒有自動跳轉請按這裡
        </button>
    </form>

    <script>
        document.getElementById('ecpay-map-form').submit();
    </script>
@endsection
