<?php

namespace App\Integrations\Registrars\Spaceship\API;

use App\Exceptions\DomainRegistrationException;
use App\Integrations\Registrars\Spaceship\Spaceship;
use Illuminate\Support\Facades\Cache;

/**
 * Registration, renewal, restore and transfer are asynchronous: they return the id of an operation to follow
 * with AsyncOperations.
 */
class Domains extends Spaceship
{
    // Spaceship allows 5 availability checks per domain in 300 seconds, and the registration pages ask about
    // the same domain several times over
    private const CHECK_CACHE_SECONDS = 120;

    public function check(string $domain_name): array
    {
        return Cache::remember(
            "registrar.spaceship.check.$domain_name",
            self::CHECK_CACHE_SECONDS,
            fn () => $this->send('GET', $this->domainPath($domain_name, '/available'))->json(),
        );
    }

    public function info(string $domain_name): array
    {
        return $this->send('GET', $this->domainPath($domain_name))->json();
    }

    public function list(): array
    {
        $domains = [];

        do {
            $page = $this->send('GET', '/v1/domains', ['query' => ['take' => 100, 'skip' => count($domains)]])->json();
            $items = $page['items'] ?? [];
            $domains = array_merge($domains, $items);
        } while ($items && count($domains) < ($page['total'] ?? 0));

        return $domains;
    }

    /**
     * @param  array<string, mixed>  $contacts  Contact ids, see Contacts
     */
    public function register(string $domain_name, int $years, array $contacts, string $privacy_level): string
    {
        return $this->start($this->domainPath($domain_name), [
            // Renewals are asked for, and invoiced, by the control panel
            'autoRenew' => false,
            'years' => $years,
            'privacyProtection' => $this->privacy($privacy_level),
            'contacts' => $contacts,
        ]);
    }

    /**
     * @param  string  $expires  The current expiration date exactly as info() gives it. Spaceship refuses the
     *                           renewal if it doesn't match, which stops one being bought twice
     */
    public function renew(string $domain_name, int $years, string $expires): string
    {
        return $this->start($this->domainPath($domain_name, '/renew'), [
            'years' => $years,
            'currentExpirationDate' => $expires,
        ]);
    }

    public function restore(string $domain_name): string
    {
        return $this->start($this->domainPath($domain_name, '/restore'));
    }

    public function transfer(string $domain_name, string $auth_code, array $contacts, string $privacy_level): string
    {
        return $this->start($this->domainPath($domain_name, '/transfer'), [
            'autoRenew' => false,
            'privacyProtection' => $this->privacy($privacy_level),
            'contacts' => $contacts,
            'authCode' => $auth_code,
        ]);
    }

    public function transferStatus(string $domain_name): array
    {
        return $this->send('GET', $this->domainPath($domain_name, '/transfer'))->json();
    }

    private function privacy(string $level): array
    {
        return ['level' => $level, 'userConsent' => true];
    }

    private function start(string $path, ?array $body = null): string
    {
        $response = $this->send('POST', $path, $body === null ? [] : ['json' => $body]);
        $operation_id = $response->header('spaceship-async-operationid');

        if (! $operation_id) {
            throw new DomainRegistrationException('Spaceship accepted the request without saying how to follow it');
        }

        return $operation_id;
    }
}
