<?php
/**
 * Shared working-day TAT calculator for AP Assign & AP Report.
 * Excludes all Sundays and the specified Government Holidays.
 */
if (!function_exists('calculateApWorkingDays')) {
    function calculateApWorkingDays(DateTime $start, DateTime $end): int {
        static $govHolidaysYmd = [
            '2026-01-01' => true, // New Year
            '2026-01-15' => true, // Pongal
            '2026-01-16' => true, // Thiruvalluvar Day
            '2026-01-26' => true, // Republic Day
            '2026-05-01' => true, // Labour Day
            '2026-08-15' => true, // Independence Day
            '2026-10-02' => true, // Gandhi Jayanti
            '2026-10-19' => true, // Ayudha Pooja
            '2026-11-07' => true, // Diwali
            '2026-11-08' => true, // Diwali
        ];
        static $fixedAnnualMd = [
            '01-01' => true,
            '01-26' => true,
            '05-01' => true,
            '08-15' => true,
            '10-02' => true,
        ];

        $startDate = (clone $start)->setTime(0, 0, 0);
        $endDate   = (clone $end)->setTime(0, 0, 0);

        if ($startDate == $endDate) {
            return 0;
        }

        $sign = 1;
        if ($endDate < $startDate) {
            $sign = -1;
            $tmp = $startDate;
            $startDate = $endDate;
            $endDate = $tmp;
        }

        $days = 0;
        $cursor = (clone $startDate)->modify('+1 day');
        while ($cursor <= $endDate) {
            $isSunday = ((int)$cursor->format('w') === 0);
            $ymd = $cursor->format('Y-m-d');
            $md  = $cursor->format('m-d');
            $isHoliday = isset($govHolidaysYmd[$ymd]) || isset($fixedAnnualMd[$md]);
            if (!$isSunday && !$isHoliday) {
                $days++;
            }
            $cursor->modify('+1 day');
        }

        return $sign * $days;
    }
}
