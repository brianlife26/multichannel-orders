#!/usr/bin/env bash
# 產生上傳到主機用的 zip（MS9-T2）。
#
# 在 Sail 容器裡執行（專案根目錄）：
#   docker compose exec -T laravel.test bash scripts/package.sh
# 只檢查一個現成的 zip：
#   docker compose exec -T laravel.test bash scripts/package.sh --verify dist/<檔名>.zip
#
# 做法：
#   1. 已追蹤的檔案有未 commit 的改動就停下，確保 zip 內容等於某個 commit。
#   2. 用 git archive HEAD 把已 commit 的檔案解到暫存目錄；.env、node_modules/、
#      vendor/、public/build/ 本來就不在 git 裡。再刪掉 tests/。
#   3. 在暫存目錄裡 composer install --no-dev、npm ci、npm run build，
#      然後刪掉 node_modules/。專案本身的 vendor/ 與 node_modules/ 完全不動。
#   4. 壓成 dist/multichannel-orders-<commit 短碼>.zip，並檢查內容。
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="$PROJECT_ROOT/dist"

# 必須在 zip 裡的檔案
REQUIRED=(
    "artisan"
    "vendor/autoload.php"
    "public/index.php"
    "public/build/manifest.json"
)

# 不得出現在 zip 裡的路徑（比對 zip 內每一筆路徑的開頭）
FORBIDDEN_PREFIXES=(
    ".env"
    "node_modules/"
    ".git/"
    "tests/"
    "vendor/fakerphp/"
    "vendor/pestphp/"
    "vendor/phpunit/"
    "vendor/mockery/"
)
# 例外：.env.example 要保留，給主機上建立 .env 時參考
ALLOWED_EXACT=(
    ".env.example"
)

fail() {
    echo "錯誤：$*" >&2
    exit 1
}

verify_zip() {
    local zip_file="$1"
    [ -f "$zip_file" ] || fail "找不到 $zip_file"

    local entries
    entries="$(zipinfo -1 "$zip_file")" || fail "無法讀取 $zip_file"

    local problems=0 path prefix allowed ok

    for path in "${REQUIRED[@]}"; do
        if ! grep -qxF "$path" <<<"$entries"; then
            echo "缺少：$path" >&2
            problems=$((problems + 1))
        fi
    done

    while IFS= read -r path; do
        [ -n "$path" ] || continue
        allowed=0
        for ok in "${ALLOWED_EXACT[@]}"; do
            [ "$path" = "$ok" ] && allowed=1
        done
        [ "$allowed" -eq 1 ] && continue
        for prefix in "${FORBIDDEN_PREFIXES[@]}"; do
            if [[ "$path" == "$prefix"* ]]; then
                echo "不該出現：$path" >&2
                problems=$((problems + 1))
                continue 2
            fi
        done
        # .env 也可能藏在子目錄（例如 public/.env）；vendor/ 裡套件自帶的範例檔不算
        if [[ "$path" != vendor/* && "$path" == */.env* ]]; then
            echo "不該出現：$path" >&2
            problems=$((problems + 1))
        fi
    done <<<"$entries"

    if [ "$problems" -gt 0 ]; then
        fail "zip 檢查沒過，共 $problems 項：$zip_file"
    fi
    echo "zip 檢查通過：$zip_file（$(wc -l <<<"$entries") 筆）"
}

if [ "${1:-}" = "--verify" ]; then
    [ -n "${2:-}" ] || fail "用法：scripts/package.sh --verify <zip 檔>"
    verify_zip "$2"
    exit 0
fi

for tool in git composer npm zip zipinfo; do
    command -v "$tool" >/dev/null 2>&1 || fail "找不到 $tool，請在 Sail 容器裡執行"
done

cd "$PROJECT_ROOT"
# 掛載進容器的目錄擁有者和容器使用者不同，git 會拒絕操作，這裡只對本次指令放行
GIT=(git -c "safe.directory=$PROJECT_ROOT")

# 只看已追蹤檔案的改動；未追蹤的檔案本來就不會被 git archive 包進去
if [ -n "$("${GIT[@]}" status --porcelain --untracked-files=no)" ]; then
    "${GIT[@]}" status --short --untracked-files=no >&2
    fail "工作區有未 commit 的改動，請先 commit 再打包"
fi

COMMIT="$("${GIT[@]}" rev-parse --short HEAD)"
ZIP_NAME="multichannel-orders-$COMMIT.zip"
STAGE="$(mktemp -d /tmp/package-XXXXXX)"
trap 'rm -rf "$STAGE"' EXIT

echo "==> 取出 commit $COMMIT 到暫存目錄"
"${GIT[@]}" archive --format=tar HEAD | tar -x -C "$STAGE"
rm -rf "$STAGE/tests"

cd "$STAGE"

echo "==> composer install --no-dev"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "==> npm ci 與 npm run build"
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules

echo "==> 壓縮"
mkdir -p "$DIST_DIR"
rm -f "$DIST_DIR/$ZIP_NAME"
# -X 不存檔案擁有者等額外屬性，-y 把符號連結存成連結本身
zip -qrXy "$DIST_DIR/$ZIP_NAME" .

cd "$PROJECT_ROOT"
verify_zip "$DIST_DIR/$ZIP_NAME"
echo "完成：dist/$ZIP_NAME（$(du -h "$DIST_DIR/$ZIP_NAME" | cut -f1)）"
