<?php
/**
 * Shared 2-day due date helper (skipping Sundays) for CE -> QC assign pages:
 * - Received before 14:00 (2 PM): +1 working day (skipping Sunday)
 * - Received at/after 14:00 (2 PM): +2 working days (skipping Sunday)
 */
if (!function_exists('uqComputeDueDate')) {
    function uqComputeDueDate($receivedDateTime, $fallbackDate = null) {
        $raw = trim((string)$receivedDateTime);
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') {
            $raw = trim((string)$fallbackDate);
        }
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return '';
        }
        $hasTime = (strlen($raw) > 10 && preg_match('/\d{2}:\d{2}/', $raw));
        $hour = $hasTime ? (int)date('H', $ts) : 0;
        $daysToAdd = ($hour >= 14) ? 2 : 1;

        $dt = new DateTime(date('Y-m-d', $ts));
        $added = 0;
        while ($added < $daysToAdd) {
            $dt->modify('+1 day');
            if ((int)$dt->format('w') !== 0) { // 0 = Sunday
                $added++;
            }
        }
        return $dt->format('Y-m-d');
    }
}

if (!function_exists('uqDaysRemaining')) {
    function uqDaysRemaining($dueDateYmd) {
        if (empty($dueDateYmd)) return 0;
        $today = new DateTime(date('Y-m-d'));
        $due = new DateTime(substr((string)$dueDateYmd, 0, 10));
        return (int)$today->diff($due)->format('%r%a');
    }
}
