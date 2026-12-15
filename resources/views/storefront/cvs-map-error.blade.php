@extends('storefront.layout')

@section('title', '選擇門市失敗')

@section('content')
    <div class="space-y-4">
        <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-red-800" role="alert">
            {{ $message }}
        </div>
        <p class="text-sm text-slate-600">請從下單後的訂單頁網址重新選擇門市，或回到 <a href="{{ route('storefront.checkout') }}" class="underline">官網下單頁</a>。</p>
    </div>
@endsection
