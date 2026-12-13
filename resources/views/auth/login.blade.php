@extends('layouts.guest')

@section('title', '登入')

@section('content')
    <div class="w-full max-w-sm rounded-xl bg-white p-8 shadow">
        <h1 class="mb-1 text-xl font-semibold">多通路訂單後台</h1>
        <p class="mb-6 text-sm text-slate-500">請用後台帳號登入</p>

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                @error('email')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium">密碼</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                @error('password')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                記住我
            </label>

            <button type="submit" class="w-full rounded-md bg-sky-600 px-4 py-2 font-medium text-white hover:bg-sky-700">
                登入
            </button>
        </form>
    </div>
@endsection
