<?php

/**
 * Payroll report — pay-period parsing, classification labels, posting text.
 */
final class PayrollReportPeriod
{
    public static function formatMonthYearReference(int $monthNum, int $year): string
    {
        $months = ['', 'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN',
            'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
        $mon = ($monthNum >= 1 && $monthNum <= 12) ? $months[$monthNum] : 'UNK';

        return "{$mon}-{$year}";
    }

    /**
     * Format a "MM/DD/YYYY" doc_date into "MMM DD" for the TEXT FTP suffix.
     * Example: "10/30/2025" → "OCT 30"
     */
    public static function formatPayoutDate(string $docDate): string
    {
        $months = [
            '01' => 'JAN', '02' => 'FEB', '03' => 'MAR', '04' => 'APR',
            '05' => 'MAY', '06' => 'JUN', '07' => 'JUL', '08' => 'AUG',
            '09' => 'SEP', '10' => 'OCT', '11' => 'NOV', '12' => 'DEC',
        ];
        $parts = explode('/', $docDate);
        if (count($parts) < 2) {
            return $docDate;
        }
        $mon = $months[str_pad($parts[0], 2, '0', STR_PAD_LEFT)] ?? $parts[0];
        $day = ltrim($parts[1], '0') ?: '0';

        return "{$mon} {$day}";
    }

    public static function buildPostingText(string $periodCover, string $docDate): string
    {
        $cover = strtoupper(trim(str_replace(',', '', $periodCover)));
        if ($cover === '') {
            $cover = strtoupper(self::formatPayoutDate($docDate));
        }
        $payoutDateText = self::formatPayoutDate($docDate);

        return "SALARY FTP {$cover} | {$payoutDateText} PAYOUT";
    }

    public static function expandClassification(string $classification): string
    {
        $map = [
            'WHSE' => 'WAREHOUSE', 'WH' => 'WAREHOUSE',
            'WRHS' => 'WAREHOUSE', 'MGR' => 'MANAGER',
            'MNGR' => 'MANAGER', 'MGMT' => 'MANAGER',
            'PRO' => 'PROMO', 'OFC' => 'OFFICE',
            'OFF' => 'OFFICE', 'OFFICE' => 'OFFICE',
            'MANAGER' => 'MANAGER', 'WAREHOUSE' => 'WAREHOUSE',
            'PROMO' => 'PROMO',
        ];

        return $map[strtoupper(trim($classification))] ?? strtoupper(trim($classification));
    }

    public static function is1stPeriod(string $text): bool
    {
        return stripos($text, '1ST') !== false
            || preg_match('/-\s*1\b/', $text) === 1
            || preg_match('/\bPERIOD\s+1\b/i', $text) === 1;
    }

    /**
     * Returns the correct end-of-period day for the 2nd half.
     * - 1st period always uses day 15.
     * - 2nd period uses day 30 for all months, EXCEPT February which uses
     *   the actual last day (28 or 29 for leap years).
     */
    public static function getPayrollDay(bool $is1st, int $monthNum, int $year): int
    {
        if ($is1st) {
            return 15;
        }
        if ($monthNum === 2) {
            return (int)date('t', mktime(0, 0, 0, 2, 1, $year > 0 ? $year : (int)date('Y')));
        }

        return 30;
    }

    public static function extractMonthNumber(string $text): int
    {
        $upper = strtoupper($text);
        $map = [
            'JANUARY' => 1, 'FEBRUARY' => 2, 'MARCH' => 3,
            'APRIL' => 4, 'MAY' => 5, 'JUNE' => 6,
            'JULY' => 7, 'AUGUST' => 8, 'SEPTEMBER' => 9,
            'OCTOBER' => 10, 'NOVEMBER' => 11, 'DECEMBER' => 12,
            'JAN' => 1, 'FEB' => 2, 'MAR' => 3,
            'APR' => 4, 'JUN' => 6, 'JUL' => 7,
            'AUG' => 8, 'SEP' => 9, 'OCT' => 10,
            'NOV' => 11, 'DEC' => 12,
        ];
        foreach ($map as $name => $num) {
            if (strpos($upper, $name) !== false) {
                return $num;
            }
        }

        return 0;
    }

    public static function extractYear(string $text): int
    {
        if (preg_match('/\b(20\d{2})\b/', $text, $m)) {
            return (int)$m[1];
        }

        return (int)date('Y');
    }
}
