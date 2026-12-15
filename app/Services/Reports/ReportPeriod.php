<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * 報表與訂單列表共用的期間：起訖都是「台北時間的日期」，含頭含尾。
 *
 * 資料庫的時間存 UTC（config/app.php 的 timezone），所以查詢時把台北時間的
 * 起日 00:00 與迄日隔天 00:00 換成 UTC 再比，午夜前後的訂單才不會算到隔壁那天。
 * 報表頁和訂單列表都走這裡，兩邊的筆數才對得起來。
 */
final class ReportPeriod
{
    public const TIMEZONE = 'Asia/Taipei';

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * 從網址參數建立期間。只填一邊時當作只查那一天；起日晚於迄日時對調。
     * 兩邊都沒填、格式不對、不是字串，回傳 null（呼叫端自己決定預設）。
     */
    public static function fromInput(mixed $from, mixed $to): ?self
    {
        $fromDate = self::parseDate($from);
        $toDate = self::parseDate($to);

        // 有填但格式不對，整個期間不算數，不要只用另一邊悄悄查出不一樣的結果。
        if ((self::filled($from) && $fromDate === null) || (self::filled($to) && $toDate === null)) {
            return null;
        }

        $fromDate ??= $toDate;
        $toDate ??= $fromDate;

        if ($fromDate === null || $toDate === null) {
            return null;
        }

        return $fromDate->greaterThan($toDate)
            ? new self($toDate, $fromDate)
            : new self($fromDate, $toDate);
    }

    /** 本月 1 日到今天（台北時間）。報表頁沒帶期間時用這個。 */
    public static function currentMonth(?CarbonImmutable $now = null): self
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->startOfDay();

        return new self($today->startOfMonth(), $today);
    }

    /** 查詢下限（含），UTC。 */
    public function startsAtUtc(): CarbonImmutable
    {
        return $this->from->startOfDay()->utc();
    }

    /** 查詢上限（不含）：迄日隔天 00:00，UTC。 */
    public function endsBeforeUtc(): CarbonImmutable
    {
        return $this->to->addDay()->startOfDay()->utc();
    }

    /** 把期間條件加到查詢上。 */
    public function apply(Builder $query, string $column = 'created_at'): Builder
    {
        return $query
            ->where($column, '>=', $this->startsAtUtc())
            ->where($column, '<', $this->endsBeforeUtc());
    }

    public function fromDate(): string
    {
        return $this->from->format('Y-m-d');
    }

    public function toDate(): string
    {
        return $this->to->format('Y-m-d');
    }

    /** 給 route() 用的網址參數。 */
    public function query(): array
    {
        return ['from' => $this->fromDate(), 'to' => $this->toDate()];
    }

    private static function filled(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);

        // createFromFormat 會把 2026-02-31 進位成 3 月 3 日，進位過的就不是合法日期。
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
