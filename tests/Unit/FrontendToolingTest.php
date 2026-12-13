<?php

// 防呆：MS1-T4 的前端設定被改掉時要失敗。
// 在 Windows 上用 Docker 掛載專案資料夾，容器內收不到檔案變動通知，Vite 必須輪詢；
// 輪詢不排除 vendor 會讓編譯慢到熱更新不能用；HMR host 不是 localhost 時主機瀏覽器連不到。

$root = dirname(__DIR__, 2);

test('vite polls for file changes and skips vendor', function () use ($root) {
    $config = file_get_contents($root.'/vite.config.js');

    expect($config)
        ->toMatch('/usePolling:\s*true/')
        ->toContain("'**/vendor/**'")
        ->toMatch("/hmr:\s*\{\s*host:\s*'localhost'/")
        ->toMatch("/host:\s*'0\.0\.0\.0'/");
});

test('alpine is installed and started from app.js', function () use ($root) {
    $package = json_decode(file_get_contents($root.'/package.json'), true);
    $appJs = file_get_contents($root.'/resources/js/app.js');

    expect($package['devDependencies'])->toHaveKeys(['alpinejs', 'tailwindcss', '@tailwindcss/vite'])
        ->and($appJs)->toContain("import Alpine from 'alpinejs'")
        ->and($appJs)->toContain('Alpine.start()');
});
