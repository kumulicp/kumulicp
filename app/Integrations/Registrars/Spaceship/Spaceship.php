<?php

namespace App\Integrations\Registrars\Spaceship;

use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Base client for the Spaceship API (https://spaceship.dev/api). Every failure is thrown, with the HTTP status
 * as the exception code (0 when nothing answered):
 *
 *  - RegistrarUnavailableException: no answer, a server error, rate limited, or the credentials were not accepted
 *  - DomainRegistrationException: Spaceship refused the request
 */
class Spaceship
{
    public const DEFAULT_URL = 'https://spaceship.dev/api';

    /**
     * @param  array<string, mixed>  $options  Guzzle options: 'json' or 'query'
     */
    protected function send(string $method, string $path, array $options = []): Response
    {
        $url = rtrim(config('domains.registrars.spaceship.url') ?: self::DEFAULT_URL, '/').$path;

        try {
            $response = Http::withHeaders([
                'X-API-Key' => (string) config('domains.registrars.spaceship.api_key'),
                'X-API-Secret' => (string) config('domains.registrars.spaceship.api_secret'),
            ])->acceptJson()->timeout(10)->send($method, $url, $options);
        } catch (ConnectionException $e) {
            Log::warning('Spaceship is unreachable: '.$e->getMessage());

            throw new RegistrarUnavailableException(__('organization.domain.denied.registrar_unavailable'), 0, $e);
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();
        $message = $this->errorMessage($response);

        if (in_array($status, [401, 403])) {
            Log::critical("Spaceship did not accept the API credentials or their scopes: $message");
        } else {
            Log::warning("Spaceship $method $path: [$status] $message");
        }

        if (in_array($status, [401, 403, 429]) || $status >= 500) {
            throw new RegistrarUnavailableException(__('organization.domain.denied.registrar_unavailable'), $status);
        }

        throw new DomainRegistrationException($message, $status);
    }

    // Errors come back as problem+json: a detail, and for a 422 the fields that were wrong
    private function errorMessage(Response $response): string
    {
        $fields = collect($response->json('data'))
            ->map(fn ($error) => ($error['field'] ?? '').': '.($error['details'] ?? ''))
            ->implode(', ');

        return trim(($response->json('detail') ?? $response->reason()).' '.$fields);
    }

    protected function domainPath(string $domain_name, string $suffix = ''): string
    {
        return '/v1/domains/'.rawurlencode($domain_name).$suffix;
    }
}
