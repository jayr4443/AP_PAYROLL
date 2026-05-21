<?php

/**
 * Shared Active Directory settings used by interactive login (`Login::authenticate`).
 *
 * Env overrides (optional):
 *   LDAP_HOST              default CBKHIAD.cbkhi.group.local
 *   LDAP_BASE_DN           default DC=cbkhi,DC=group,DC=local
 *   LDAP_PRINCIPAL_DOMAIN  default cbkhi.group.local  (login binds as username@{this})
 */
class LdapSettings
{
    public static function host(): string
    {
        return self::envNonEmpty('LDAP_HOST', 'CBKHIAD.cbkhi.group.local');
    }

    public static function baseDn(): string
    {
        return self::envNonEmpty('LDAP_BASE_DN', 'DC=cbkhi,DC=group,DC=local');
    }

    /** Domain part of UPN for interactive login: samAccountName@{principalDomain} */
    public static function principalDomain(): string
    {
        return self::envNonEmpty('LDAP_PRINCIPAL_DOMAIN', 'cbkhi.group.local');
    }

    /**
     * Bind identity for interactive login (matches historical Login.php behaviour).
     */
    public static function interactiveBindDn(string $samAccountName): string
    {
        return trim($samAccountName) . '@' . self::principalDomain();
    }

    private static function envNonEmpty(string $key, string $default): string
    {
        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== null && trim((string)$_ENV[$key]) !== '') {
            return trim((string)$_ENV[$key]);
        }
        if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== null && trim((string)$_SERVER[$key]) !== '') {
            return trim((string)$_SERVER[$key]);
        }
        $g = getenv($key);

        return ($g !== false && trim((string)$g) !== '') ? trim((string)$g) : $default;
    }
}

