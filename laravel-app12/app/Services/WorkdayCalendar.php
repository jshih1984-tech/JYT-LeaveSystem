<?php

namespace App\Services;

use App\Models\Holiday;
use Illuminate\Support\Carbon;

class WorkdayCalendar
{
    public function countWorkDays(string $startDate, string $endDate): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        $holidays = $this->holidayDatesBetween($start, $end);
        $workDays = 0;

        while ($start->lte($end)) {
            if (!$start->isWeekend() && !isset($holidays[$start->toDateString()])) {
                $workDays++;
            }
            $start->addDay();
        }

        return $workDays;
    }

    private function holidayDatesBetween(Carbon $start, Carbon $end): array
    {
        return Holiday::query()
            ->where('is_active', true)
            ->whereBetween('holiday_date', [
                $start->copy()->subDay()->toDateString(),
                $end->copy()->addDay()->toDateString(),
            ])
            ->pluck('holiday_date')
            ->mapWithKeys(function ($date) {
                $holidayDate = Carbon::parse($date)->startOfDay();

                return [$this->observedDateFor($holidayDate)->toDateString() => true];
            })
            ->all();
    }

    private function observedDateFor(Carbon $holidayDate): Carbon
    {
        if ($holidayDate->isSaturday()) {
            return $holidayDate->copy()->subDay();
        }

        if ($holidayDate->isSunday()) {
            return $holidayDate->copy()->addDay();
        }

        return $holidayDate;
    }
}
