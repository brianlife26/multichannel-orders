<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => '請輸入 Email。',
            'email.email' => 'Email 格式不正確。',
            'password.required' => '請輸入密碼。',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            // 不說是帳號還是密碼錯，避免被拿來試探哪些 Email 有註冊。
            return back()
                ->withErrors(['email' => 'Email 或密碼錯誤。'])
                ->onlyInput('email');
        }

        // 登入後換一個新的 session id，防 session fixation。
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
