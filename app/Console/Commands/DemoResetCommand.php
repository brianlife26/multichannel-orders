<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * 把 demo 站的資料庫清空重建：所有表重新 migrate，再跑 DatabaseSeeder（角色權限、三組 demo 帳號、假訂單）。
 * 只在 APP_ENV=demo 時執行，其他環境一律拒絕，避免清掉開發或正式資料。
 */
class DemoResetCommand extends Command
{
    public const DEMO_ENV = 'demo';

    protected $signature = 'demo:reset';

    protected $description = '重設 demo 資料：清空資料庫並重新灌入 demo 帳號與假訂單（只在 APP_ENV=demo 時執行）';

    public function handle(): int
    {
        if (! $this->laravel->environment(self::DEMO_ENV)) {
            $this->error('demo:reset 只能在 APP_ENV='.self::DEMO_ENV.' 執行，目前是 '.$this->laravel->environment().'，沒有動任何資料。');

            return self::FAILURE;
        }

        $this->info('開始重設 demo 資料…');

        $exitCode = $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);

        if ($exitCode !== self::SUCCESS) {
            $this->error('重設失敗，migrate:fresh 退出碼 '.$exitCode.'。');

            return self::FAILURE;
        }

        $this->info('demo 資料已重設。');

        return self::SUCCESS;
    }
}
