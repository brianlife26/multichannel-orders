<?php

namespace App\Providers;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 每個權限代號註冊成同名的 Gate，例如 Gate::allows('shipments.manage')、路由的 can:shipments.manage。
        // 判斷依據是使用者角色在資料庫裡擁有的權限，不是寫死的角色名稱，改權限不用改程式。
        // 各 Model 的 Policy（例如之後的 OrderPolicy）也呼叫 $user->hasPermission()，和這裡同一套判斷。
        foreach (array_keys(Permission::ALL) as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

        // 登入限流：同一個 Email 加 IP，每分鐘最多 5 次。
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });
    }
}
