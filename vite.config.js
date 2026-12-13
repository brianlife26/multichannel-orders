import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        // Vite 跑在 Docker 容器內：對外監聽所有介面，瀏覽器（主機）用 localhost 連 HMR
        host: '0.0.0.0',
        hmr: {
            host: 'localhost',
        },
        // 在 Windows 上用 Docker 掛載專案資料夾時，容器內收不到檔案變動通知，改用輪詢偵測。
        // 輪詢會逐一檢查每個檔案，vendor 檔案量大，不排除會讓 Vite 常態吃高 CPU、編譯明顯變慢
        watch: {
            usePolling: true,
            interval: 1000,
            ignored: ['**/storage/framework/views/**', '**/vendor/**'],
        },
    },
});
