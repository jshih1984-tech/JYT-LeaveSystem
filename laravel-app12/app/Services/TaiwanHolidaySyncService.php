<?php

namespace App\Services;

use App\Models\Holiday;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Illuminate\Support\Carbon;

class TaiwanHolidaySyncService
{
    private ?IntlDateFormatter $lunarFormatter = null;

    public function rowsForYear(int $year): array
    {
        return [
            ...$this->solarRows($year),
            ...$this->qingmingRows($year),
            ...$this->lunarRows($year),
        ];
    }

    public function syncYear(int $year, bool $dryRun = false): array
    {
        $rows = $this->rowsForYear($year);

        if (!$dryRun) {
            foreach ($rows as $row) {
                Holiday::updateOrCreate(
                    ['holiday_date' => $row['holiday_date']],
                    [
                        'name' => $row['name'],
                        'holiday_type' => $row['holiday_type'],
                        'lunar_month' => $row['lunar_month'] ?? null,
                        'lunar_day' => $row['lunar_day'] ?? null,
                        'is_active' => true,
                        'note' => $row['note'],
                    ]
                );
            }
        }

        return $rows;
    }

    private function solarRows(int $year): array
    {
        return collect(config('taiwan_holidays.solar_fixed', []))
            ->map(fn (array $holiday) => [
                'holiday_date' => Carbon::create($year, $holiday['month'], $holiday['day'])->toDateString(),
                'name' => $holiday['name'],
                'holiday_type' => 'solar',
                'note' => $holiday['note'],
            ])
            ->all();
    }

    private function qingmingRows(int $year): array
    {
        return [[
            'holiday_date' => $this->qingmingDate($year),
            'name' => '民族掃墓節／清明節',
            'holiday_type' => 'solar',
            'note' => '中華民國國定假日',
        ]];
    }

    private function lunarRows(int $year): array
    {
        $newYear = $this->findLunarDate($year, 1, 1);
        $newYearEve = $newYear->modify('-1 day');
        $littleNewYearEve = $newYear->modify('-2 days');

        return [
            $this->lunarHolidayRow($littleNewYearEve, '小年夜', '農曆臘月最後二日'),
            $this->lunarHolidayRow($newYearEve, '農曆除夕', '農曆臘月最後一日'),
            $this->lunarHolidayRow($newYear, '春節初一', '農曆正月初一'),
            $this->lunarHolidayRow($newYear->modify('+1 day'), '春節初二', '農曆正月初二'),
            $this->lunarHolidayRow($newYear->modify('+2 days'), '春節初三', '農曆正月初三'),
            $this->lunarHolidayRow($this->findLunarDate($year, 5, 5), '端午節', '農曆五月初五'),
            $this->lunarHolidayRow($this->findLunarDate($year, 8, 15), '中秋節', '農曆八月十五'),
        ];
    }

    private function qingmingDate(int $year): string
    {
        $shortYear = $year % 100;
        $day = (int) floor($shortYear * 0.2422 + 4.81) - (int) floor($shortYear / 4);

        return Carbon::create($year, 4, $day)->toDateString();
    }

    private function findLunarDate(int $gregorianYear, int $lunarMonth, int $lunarDay): DateTimeImmutable
    {
        $timezone = new DateTimeZone(config('taiwan_holidays.lunar_timezone', 'Asia/Taipei'));
        $cursor = new DateTimeImmutable("{$gregorianYear}-01-01", $timezone);
        $end = new DateTimeImmutable("{$gregorianYear}-12-31", $timezone);

        while ($cursor <= $end) {
            $parts = $this->lunarParts($cursor);
            if ($parts['month'] === $lunarMonth && $parts['day'] === $lunarDay && !$parts['is_leap_month']) {
                return $cursor;
            }

            $cursor = $cursor->modify('+1 day');
        }

        throw new \RuntimeException("Cannot find lunar date {$lunarMonth}/{$lunarDay} in {$gregorianYear}.");
    }

    private function lunarHolidayRow(DateTimeImmutable $date, string $name, string $note): array
    {
        $parts = $this->lunarParts($date);

        return [
            'holiday_date' => $date->format('Y-m-d'),
            'name' => $name,
            'holiday_type' => 'lunar',
            'lunar_month' => $parts['month'],
            'lunar_day' => $parts['day'],
            'note' => $note,
        ];
    }

    private function lunarParts(DateTimeImmutable $date): array
    {
        $formatted = $this->lunarFormatter()->format($date);
        [, $month, $day] = explode('-', $formatted);

        return [
            'month' => (int) preg_replace('/\D/', '', $month),
            'day' => $this->lunarDayNumber($day),
            'is_leap_month' => str_contains($month, '閏'),
        ];
    }

    private function lunarFormatter(): IntlDateFormatter
    {
        return $this->lunarFormatter ??= new IntlDateFormatter(
            'zh_TW@calendar=chinese',
            IntlDateFormatter::FULL,
            IntlDateFormatter::NONE,
            config('taiwan_holidays.lunar_timezone', 'Asia/Taipei'),
            IntlDateFormatter::TRADITIONAL,
            'y-M-d'
        );
    }

    private function lunarDayNumber(string $day): int
    {
        $days = [
            '初一' => 1, '初二' => 2, '初三' => 3, '初四' => 4, '初五' => 5,
            '初六' => 6, '初七' => 7, '初八' => 8, '初九' => 9, '初十' => 10,
            '十一' => 11, '十二' => 12, '十三' => 13, '十四' => 14, '十五' => 15,
            '十六' => 16, '十七' => 17, '十八' => 18, '十九' => 19, '二十' => 20,
            '廿一' => 21, '廿二' => 22, '廿三' => 23, '廿四' => 24, '廿五' => 25,
            '廿六' => 26, '廿七' => 27, '廿八' => 28, '廿九' => 29, '三十' => 30,
        ];

        return $days[$day] ?? throw new \RuntimeException("Cannot parse lunar day {$day}.");
    }
}
