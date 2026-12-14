<?php

// 權限測試共用的小工具。Pest 只自動載入 *Test.php，這支由各測試 require_once。

use Illuminate\Support\Facades\Route;

if (! function_exists('adminRouteAbilities')) {
    /**
     * @param  bool  $getOnly  只要 GET 路由：實際打網址、比對選單連結時用；檢查有沒有掛 can 時要包含 POST 等所有路由
     * @return array<string, string|null> 後台路由名稱 => can 的權限代號（沒掛就是 null），不含首頁
     */
    function adminRouteAbilities(bool $getOnly = false): array
    {
        $abilities = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || ! str_starts_with($name, 'admin.') || $name === 'admin.dashboard') {
                continue;
            }

            if ($getOnly && ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $can = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'can:'));
            $abilities[$name] = $can === null ? null : explode(',', substr($can, 4))[0];
        }

        return $abilities;
    }
}

if (! function_exists('adminMenuLinks')) {
    /** @return list<string> 後台選單裡的連結網址，依畫面順序 */
    function adminMenuLinks(string $html): array
    {
        if (! preg_match('/<ul[^>]*data-testid="admin-menu"[^>]*>(.*?)<\/ul>/s', $html, $menu)) {
            return [];
        }

        preg_match_all('/href="([^"]+)"/', $menu[1], $links);

        return $links[1];
    }
}
