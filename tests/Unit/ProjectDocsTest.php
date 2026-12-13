<?php

// 防呆：MS1-T5 的文件骨架被刪掉，或 README 被換回 Laravel 預設內容時要失敗。

$root = dirname(__DIR__, 2);

test('project docs exist', function (string $file) use ($root) {
    expect(file_exists($root.'/'.$file))->toBeTrue("{$file} 不存在");
})->with(['README.md', 'AI_WORKFLOW.md', 'AI_LOG.md']);

test('readme is the project readme, not the laravel default', function () use ($root) {
    $readme = file_get_contents($root.'/README.md');

    expect($readme)
        ->toContain('# 多通路訂單整合後台')
        ->toContain('模擬')
        ->not->toContain('laravel-logolockup');
});
