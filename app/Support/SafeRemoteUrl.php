<?php

namespace App\Support;

/**
 * Minimal SSRF guard for user-supplied remote calendar (ICS) URLs.
 *
 * Only http/https on their default ports, no embedded credentials, and
 * every resolved address must be a public IP. This blocks localhost,
 * private LAN ranges and cloud metadata endpoints. DNS rebinding between
 * this check and the actual fetch remains a residual risk; fetching the
 * feed ourselves with a pinned address would be the next hardening step.
 */
class SafeRemoteUrl
{
    public static function isSafe(string $url): bool
    {
        $parts = parse_url(trim($url));

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $defaultPort = $scheme === 'https' ? 443 : 80;

        if (isset($parts['port']) && $parts['port'] !== $defaultPort) {
            return false;
        }

        $host = trim(strtolower($parts['host']), '[]');

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return false;
        }

        $addresses = self::resolve($host);

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = dns_get_record($host, DNS_A + DNS_AAAA) ?: [];
        $addresses = [];

        foreach ($records as $record) {
            foreach (['ip', 'ipv6'] as $key) {
                if (! empty($record[$key])) {
                    $addresses[] = $record[$key];
                }
            }
        }

        if ($addresses === []) {
            $resolved = gethostbynamel($host);
            $addresses = $resolved === false ? [] : $resolved;
        }

        return array_values(array_unique($addresses));
    }
}
