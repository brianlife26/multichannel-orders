@extends('storefront.layout')

@section('title', '前往綠界付款')

@section('content')
    {{-- 欄位與檢查碼由後端算好；HashKey、HashIV 不會出現在頁面上。 --}}
    <form id="ecpay-form" method="POST" action="{{ $action }}" class="space-y-4 text-center">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach

        <p class="text-slate-600">正在前往綠界測試環境付款頁……</p>
        <button type="submit" class="rounded-md bg-slate-800 px-4 py-2 text-white hover:bg-slate-700">
            沒有自動跳轉請按這裡
        </button>
    </form>

    <script>
        document.getElementById('ecpay-form').submit();
    </script>
@endsection
