<?php

namespace App\Services;

use App\Models\CalendarDay;
use Carbon\CarbonInterface;

class WorkingDayCounter
{
    /**
     * Count business days between two dates (inclusive), excluding weekends
     * and non-working days registered in the labor calendar.
     */
    public static function count(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        if ($start->gt($end)) {
            return 0;
        }

        $overrides = CalendarDay::query()
            ->whereDate('fecha', '>=', $start->toDateString())
            ->whereDate('fecha', '<=', $end->toDateString())
            ->get(['fecha', 'tipo'])
            ->mapWithKeys(fn (CalendarDay $day): array => [$day->fecha->toDateString() => $day->tipo])
            ->all();

        $count = 0;
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();

            if (array_key_exists($key, $overrides)) {
                if ($overrides[$key] === 'laboral') {
                    $count++;
                }
            } elseif (! $cursor->isWeekend()) {
                $count++;
            }

            $cursor->addDay();
        }

        return $count;
    }
}
