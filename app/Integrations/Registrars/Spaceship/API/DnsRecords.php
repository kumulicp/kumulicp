<?php

namespace App\Integrations\Registrars\Spaceship\API;

use App\Integrations\Registrars\Spaceship\Spaceship;

class DnsRecords extends Spaceship
{
    private const BATCH = 500;

    public function list(string $domain_name): array
    {
        $records = [];

        do {
            $page = $this->send('GET', $this->path($domain_name), ['query' => ['take' => self::BATCH, 'skip' => count($records)]])->json();
            $items = $page['items'] ?? [];
            $records = array_merge($records, $items);
        } while ($items && count($records) < ($page['total'] ?? 0));

        return $records;
    }

    // Adds records, or updates the TTL of ones already there. It does not remove anything.
    public function save(string $domain_name, array $records): void
    {
        foreach (array_chunk($records, self::BATCH) as $batch) {
            $this->send('PUT', $this->path($domain_name), ['json' => ['force' => true, 'items' => $batch]]);
        }
    }

    public function delete(string $domain_name, array $records): void
    {
        foreach (array_chunk($records, self::BATCH) as $batch) {
            $this->send('DELETE', $this->path($domain_name), ['json' => $batch]);
        }
    }

    private function path(string $domain_name): string
    {
        return '/v1/dns/records/'.rawurlencode($domain_name);
    }
}
