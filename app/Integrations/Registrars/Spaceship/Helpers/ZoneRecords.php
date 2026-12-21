<?php

namespace App\Integrations\Registrars\Spaceship\Helpers;

use App\OrgDomain;
use App\Support\Facades\Email;
use Illuminate\Support\Facades\Log;

/**
 * The DNS records the control panel wants a domain to have, in the shape Spaceship takes them.
 */
class ZoneRecords
{
    // The record types the control panel manages. Any other type in the zone is left alone.
    public const MANAGED_TYPES = ['A', 'AAAA', 'ALIAS', 'CAA', 'CNAME', 'MX', 'NS', 'TXT'];

    // Namecheap has these, Spaceship doesn't
    public const UNSUPPORTED_TYPES = ['MXE', 'URL', 'URL301', 'FRAME'];

    private const MIN_TTL = 60;

    private const MAX_TTL = 3600;

    // Nothing in the control panel asks for an MX priority
    private const MX_PREFERENCE = 10;

    public static function for(OrgDomain $domain): array
    {
        $records = [];

        if ($domain->email_server) {
            foreach (Email::requiredDNSRecords($domain) as $record) {
                $records[] = self::make($record['type'], $record['host'], $record['value']);
            }
        }

        foreach ($domain->subdomains()->with('app_instance.web_server.server')->get() as $subdomain) {
            if (empty($subdomain->value)) {
                continue;
            }

            $records[] = $subdomain->app_instance
                ? self::make('A', $subdomain->host, $subdomain->app_instance->web_server?->server?->ip, $subdomain->ttl)
                : self::make($subdomain->type, $subdomain->host, $subdomain->value, $subdomain->ttl);
        }

        return array_values(array_filter($records));
    }

    /**
     * What makes two records the same one. The TTL does not.
     */
    public static function key(array $record): string
    {
        $value = match ($record['type']) {
            'A', 'AAAA' => strtolower($record['address'] ?? ''),
            'ALIAS' => self::hostKey($record['aliasName'] ?? ''),
            'CNAME' => self::hostKey($record['cname'] ?? ''),
            'NS' => self::hostKey($record['nameserver'] ?? ''),
            'MX' => ($record['preference'] ?? '').' '.self::hostKey($record['exchange'] ?? ''),
            'CAA' => ($record['flag'] ?? 0).' '.($record['tag'] ?? '').' '.($record['value'] ?? ''),
            // TXT, which is case sensitive
            default => $record['value'] ?? '',
        };

        return $record['type'].'|'.strtolower($record['name']).'|'.$value;
    }

    private static function make(string $type, string $host, ?string $value, mixed $ttl = null): ?array
    {
        $type = strtoupper($type);

        if ($value === null || $value === '') {
            return null;
        }

        // A CNAME can't sit at the apex; ALIAS is Spaceship's way to do the same there
        if ($type === 'CNAME' && $host === '@') {
            $type = 'ALIAS';
        }

        $fields = match ($type) {
            'A', 'AAAA' => ['address' => $value],
            'ALIAS' => ['aliasName' => rtrim($value, '.')],
            'CNAME' => ['cname' => rtrim($value, '.')],
            'NS' => ['nameserver' => rtrim($value, '.')],
            'MX' => ['exchange' => rtrim($value, '.'), 'preference' => self::MX_PREFERENCE],
            'TXT' => ['value' => $value],
            'CAA' => self::caa($value),
            default => null,
        };

        if ($fields === null) {
            Log::warning("Spaceship has no $type record, so the one for $host was not published");

            return null;
        }

        $record = ['type' => $type, 'name' => $host] + $fields;

        if (is_numeric($ttl)) {
            $record['ttl'] = min(max((int) $ttl, self::MIN_TTL), self::MAX_TTL);
        }

        return $record;
    }

    // Written like a zone file, 0 issue "letsencrypt.org", or as just the certificate authority
    private static function caa(string $value): array
    {
        if (preg_match('/^\s*(\d+)\s+([a-z]+)\s+"?(.*?)"?\s*$/i', $value, $matches)) {
            return ['flag' => (int) $matches[1], 'tag' => strtolower($matches[2]), 'value' => $matches[3]];
        }

        return ['flag' => 0, 'tag' => 'issue', 'value' => trim($value, " \"")];
    }

    private static function hostKey(string $host): string
    {
        return strtolower(rtrim($host, '.'));
    }
}
