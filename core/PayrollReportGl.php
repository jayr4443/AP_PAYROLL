<?php

/**
 * GL map loading and category / account-type resolution for payroll reporting.
 */
final class PayrollReportGl
{
    /**
     * Loads all active GL accounts joined with their latest category item.
     *
     * @return list<array<string, mixed>>
     */
    public static function loadMap(\PDO $conn): array
    {
        $stmt = $conn->query(
            "SELECT ga.account_id,
                    ga.account_number,
                    ga.account_name,
                    ga.account_type,
                    ga.spgl_indicator,
                    ga.assignment,
                    ga.reference_key,
                    c.category_id,
                    c.category_name
               FROM tbl_gl_accounts ga
               LEFT JOIN (
                   SELECT ci1.*
                     FROM tbl_category_items ci1
                    INNER JOIN (
                        SELECT account_id, MAX(cat_item_id) AS max_id
                          FROM tbl_category_items
                         GROUP BY account_id
                    ) latest ON latest.max_id = ci1.cat_item_id
               ) ci ON ci.account_id = ga.account_id
               LEFT JOIN tbl_category c ON c.category_id = ci.category_id
              WHERE ga.account_status = 1"
        );

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function normalizeSearchToken(string $text): string
    {
        $up = strtoupper(trim($text));

        return (string)preg_replace('/[^A-Z0-9]/', '', $up);
    }

    /**
     * @param list<array<string, mixed>> $glMap
     * @param list<string>               $include
     * @param list<string>               $exclude
     *
     * @return array<string, mixed>|null
     */
    public static function findByCategory(array $glMap, array $include, array $exclude): ?array
    {
        foreach ($glMap as $gl) {
            $hayRaw = strtoupper(
                trim((string)($gl['category_name'] ?? '')) . ' ' .
                trim((string)($gl['account_name'] ?? '')) . ' ' .
                trim((string)($gl['reference_key'] ?? ''))
            );
            $hay = self::normalizeSearchToken($hayRaw);

            $hit = false;
            foreach ($include as $kw) {
                $kwNorm = self::normalizeSearchToken($kw);
                if ($kwNorm !== '' && strpos($hay, $kwNorm) !== false) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }

            foreach ($exclude as $kw) {
                $kwNorm = self::normalizeSearchToken($kw);
                if ($kwNorm !== '' && strpos($hay, $kwNorm) !== false) {
                    $hit = false;
                    break;
                }
            }
            if ($hit) {
                return $gl;
            }
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $glMap
     *
     * @return array<string, mixed>|null
     */
    public static function findByAccountNumber(array $glMap, string $accountNumber): ?array
    {
        $needle = trim($accountNumber);
        if ($needle === '') {
            return null;
        }

        foreach ($glMap as $gl) {
            if (trim((string)($gl['account_number'] ?? '')) === $needle) {
                return $gl;
            }
        }

        return null;
    }

    public static function adjustmentLooksLikeEmployeePremium(array $adj): bool
    {
        $pseudoGl = [[
            'category_name' => trim((string)($adj['category_name'] ?? '')) . ' ' . trim((string)($adj['account_name'] ?? '')),
            'account_name' => trim((string)($adj['account_name'] ?? '')),
            'reference_key' => trim((string)($adj['reference_key'] ?? '')),
        ]];

        return self::findByCategory($pseudoGl, [
            'SSS EE', 'SSS PREMIUM', 'SSS EMPLOYEE',
            'PHIC EE', 'PHIC PREMIUM', 'PHIC EMPLOYEE', 'PHILHEALTH EE',
            'HDMF EE', 'HDMF PREMIUM', 'HDMF EMPLOYEE', 'PAGIBIG EE',
        ], []) !== null;
    }

    /**
     * Determines SAP account type (S/D/K) from category name and GL assignment.
     */
    public static function resolveAccountType(string $categoryName, string $glAssignment, string $glAccountType = ''): string
    {
        $type = strtoupper(trim($glAccountType));
        if (in_array($type, ['S', 'D', 'K'], true)) {
            return $type;
        }

        $assign = strtoupper(trim($glAssignment));
        if (in_array($assign, ['S', 'D', 'K'], true)) {
            return $assign;
        }
        if (strpos($assign, 'CUSTOMER') !== false) {
            return 'D';
        }
        if (strpos($assign, 'VENDOR') !== false) {
            return 'K';
        }

        $cat = strtoupper(trim($categoryName));
        if (strpos($cat, 'PAY ITEM') !== false) {
            return 'D';
        }
        if (strpos($cat, 'PAYITEM') !== false) {
            return 'D';
        }
        if (strpos($cat, 'VALE') !== false) {
            return 'K';
        }
        if (strpos($cat, 'ATD') !== false) {
            return 'D';
        }
        if (strpos($cat, 'LBR') !== false) {
            return 'D';
        }
        if (strpos($cat, 'CAR INSURANCE') !== false) {
            return 'D';
        }
        if (strpos($cat, 'CAR INS') !== false) {
            return 'D';
        }
        if (strpos($cat, 'HMO') !== false) {
            return 'D';
        }

        return 'S';
    }

    public static function isLoanDeductionCategory(string $categoryName): bool
    {
        $cat = strtoupper(trim($categoryName));
        if ($cat === '') {
            return false;
        }

        return strpos($cat, 'LOAN DEDUCTION') !== false
            || strpos($cat, 'LOAN DEDUCTIONS') !== false
            || strpos($cat, 'LOANS') !== false;
    }

    public static function isOtherIncomeCategory(string $categoryName): bool
    {
        $cat = strtoupper(trim($categoryName));
        if ($cat === '') {
            return false;
        }

        return strpos($cat, 'OTHER INCOME') !== false;
    }
}
