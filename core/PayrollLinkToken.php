<?php

/**
 * Signed, time-limited tokens for deep links (email / notifications) to Payroll Report.
 * Set PAYROLL_LINK_SECRET in .env for production (long random string).
 */
class PayrollLinkToken
{
    private const VERSION = 1;
    private const DEFAULT_TTL = 1209600; // 14 days

    /** @return non-empty-string */
    private static function signingKey(): string
    {
        $raw = $_ENV['PAYROLL_LINK_SECRET'] ?? getenv('PAYROLL_LINK_SECRET');
        if ($raw === false || $raw === null || $raw === '') {
            $raw = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'ap_payroll_default_link_secret';
        }
        return hash('sha256', (string)$raw, true);
    }

    /**
     * @param list<int> $summaryIds
     * @return non-empty-string URL-safe token
     */
    public static function createForSummaryIds(array $summaryIds, ?int $ttlSeconds = null): string
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int)$id, $summaryIds),
            static fn ($id) => $id > 0
        )));
        sort($ids);
        if ($ids === []) {
            throw new InvalidArgumentException('No valid summary IDs for payroll link token.');
        }

        $ttl   = $ttlSeconds ?? self::DEFAULT_TTL;
        $exp   = time() + max(60, $ttl);
        $payload = json_encode([
            'v'   => self::VERSION,
            'ids' => $ids,
            'exp' => $exp,
        ], JSON_UNESCAPED_SLASHES);

        $sig = hash_hmac('sha256', $payload, self::signingKey(), true);
        $raw = $payload . "\0" . $sig;

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * @return list<int>|null Valid sorted summary IDs, or null if invalid/expired
     */
    public static function verify(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $bin = base64_decode(strtr($token, '-_', '+/'), true);
        if ($bin === false || strpos($bin, "\0") === false) {
            return null;
        }

        [$payload, $sig] = explode("\0", $bin, 2);
        if ($payload === '' || $sig === '') {
            return null;
        }

        $expected = hash_hmac('sha256', $payload, self::signingKey(), true);
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $data = json_decode($payload, true);
        if (!is_array($data) || (int)($data['v'] ?? 0) !== self::VERSION) {
            return null;
        }

        if ((int)($data['exp'] ?? 0) < time()) {
            return null;
        }

        $ids = $data['ids'] ?? [];
        if (!is_array($ids)) {
            return null;
        }

        $out = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int)$id, $ids),
            static fn ($id) => $id > 0
        )));
        sort($out);

        return $out === [] ? null : $out;
    }
}
