<?php

/**
 * Fuzzy matching for maintenance labels (company name, counter name, category name).
 * Exact normalized collisions should be handled separately in each model.
 */
class MaintenanceSimilarity
{
    public static function normalizeComparable(string $s): string
    {
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[\s\.\,\-\_]+/u', '', $s);
        return $s;
    }

    public static function isFuzzyDuplicateName(string $a, string $b): bool
    {
        $a = trim($a);
        $b = trim($b);
        if ($a === '' || $b === '') {
            return false;
        }
        if (strcasecmp($a, $b) === 0) {
            return true;
        }
        $na = self::normalizeComparable($a);
        $nb = self::normalizeComparable($b);
        if ($na === '' || $nb === '') {
            return false;
        }
        if ($na === $nb) {
            return true;
        }
        $la = strlen($na);
        $lb = strlen($nb);
        if ($la >= 3 && $lb >= 3) {
            if (str_contains($na, $nb) || str_contains($nb, $na)) {
                return true;
            }
        }
        $maxLen = max($la, $lb);
        if ($maxLen > 0) {
            $dist = levenshtein($na, $nb);
            $maxDist = max(2, (int)ceil($maxLen * 0.25));
            if ($dist <= $maxDist) {
                return true;
            }
        }
        similar_text($a, $b, $pct);
        return $pct >= 82.0;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{id:int|string,name:string}>
     */
    public static function findSimilarNames(
        string $needle,
        array $rows,
        string $idKey,
        string $nameKey,
        $excludeId = null
    ): array {
        $out = [];
        foreach ($rows as $row) {
            $id = $row[$idKey] ?? null;
            if ($excludeId !== null && (int)$id === (int)$excludeId) {
                continue;
            }
            $name = (string)($row[$nameKey] ?? '');
            if ($name === '') {
                continue;
            }
            if (self::isFuzzyDuplicateName($needle, $name)) {
                $out[] = ['id' => $id, 'name' => $name];
            }
        }
        return $out;
    }
}
