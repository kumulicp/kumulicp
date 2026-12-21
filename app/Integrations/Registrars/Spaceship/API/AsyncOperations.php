<?php

namespace App\Integrations\Registrars\Spaceship\API;

use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarUnavailableException;
use App\Integrations\Registrars\Spaceship\Spaceship;
use Illuminate\Support\Sleep;

class AsyncOperations extends Spaceship
{
    public const PENDING = 'pending';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    // How long a caller waits for an operation before leaving it to be picked up later
    private const ATTEMPTS = 5;

    private const SECONDS_BETWEEN = 2;

    public function status(string $operation_id): string
    {
        return $this->send('GET', '/v1/async-operations/'.rawurlencode($operation_id))->json('status') ?? self::PENDING;
    }

    // As status(), but null when Spaceship no longer knows the operation
    public function find(string $operation_id): ?string
    {
        try {
            return $this->status($operation_id);
        } catch (RegistrarUnavailableException $e) {
            throw $e;
        } catch (DomainRegistrationException) {
            return null;
        }
    }

    /**
     * The operation's status once it is finished, or PENDING if it still isn't after a few seconds. A status that
     * can't be read is pending too: the operation was accepted and goes on without us.
     */
    public function await(string $operation_id): string
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            Sleep::for(self::SECONDS_BETWEEN)->seconds();

            try {
                $status = $this->status($operation_id);
            } catch (RegistrarUnavailableException) {
                return self::PENDING;
            }

            if ($status !== self::PENDING) {
                return $status;
            }
        }

        return self::PENDING;
    }
}
