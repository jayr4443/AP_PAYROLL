<?php

/**
 * Resolves SAP counter code from vw_counter using period + classification heuristics.
 */
final class PayrollReportCounter
{
    public static function resolve(int $companyCodeId, bool $is1st, string $classification, \PDO $conn): string
    {
        if ($companyCodeId <= 0) {
            return '';
        }

        $classification = PayrollReportPeriod::expandClassification($classification);
        $periodKw = $is1st ? '1ST' : '2ND';
        $baseWhere = 'WHERE company_code_id = :cid';

        if ($classification !== '') {
            foreach ([true, false] as $activeOnly) {
                $sql = "SELECT counter_code FROM vw_counter {$baseWhere}
                          AND UPPER(counter_name) LIKE :period
                          AND UPPER(counter_name) LIKE :class"
                    . ($activeOnly ? ' AND counter_status = 1' : '')
                    . ' ORDER BY counter_code ASC LIMIT 1';
                $stmt = $conn->prepare($sql);
                $stmt->bindValue(':cid', $companyCodeId, \PDO::PARAM_INT);
                $stmt->bindValue(':period', "%{$periodKw}%");
                $stmt->bindValue(':class', "%{$classification}%");
                $stmt->execute();
                $val = $stmt->fetchColumn();
                if ($val !== false) {
                    return (string)$val;
                }
            }

            $stmt = $conn->prepare(
                "SELECT counter_code FROM vw_counter {$baseWhere}
                   AND UPPER(counter_name) LIKE :class
                 ORDER BY counter_code ASC LIMIT 1"
            );
            $stmt->bindValue(':cid', $companyCodeId, \PDO::PARAM_INT);
            $stmt->bindValue(':class', "%{$classification}%");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val !== false) {
                return (string)$val;
            }
        }

        $stmt = $conn->prepare(
            "SELECT counter_code FROM vw_counter {$baseWhere}
               AND UPPER(counter_name) LIKE :period
             ORDER BY counter_code ASC LIMIT 1"
        );
        $stmt->bindValue(':cid', $companyCodeId, \PDO::PARAM_INT);
        $stmt->bindValue(':period', "%{$periodKw}%");
        $stmt->execute();
        $val = $stmt->fetchColumn();

        return $val !== false ? (string)$val : '';
    }
}
