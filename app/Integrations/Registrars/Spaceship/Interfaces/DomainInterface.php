<?php

namespace App\Integrations\Registrars\Spaceship\Interfaces;

use App\Contracts\Registrar\RegistrarDomainContract;
use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarOperationPendingException;
use App\Exceptions\RegistrarUnavailableException;
use App\Integrations\Registrars\Spaceship\API\AsyncOperations;
use App\Integrations\Registrars\Spaceship\API\Contacts;
use App\Integrations\Registrars\Spaceship\API\DnsRecords;
use App\Integrations\Registrars\Spaceship\API\Domains;
use App\Integrations\Registrars\Spaceship\Helpers\ContactDetails;
use App\Integrations\Registrars\Spaceship\Helpers\ZoneRecords;
use App\Support\Domains\DomainManager;
use Closure;
use Illuminate\Support\Carbon;

class DomainInterface extends DomainManager implements RegistrarDomainContract
{
    public function info(): array
    {
        return (new RegistrarInterface)->info($this->domain->name);
    }

    public function transfer(string $epp_code): void
    {
        // The id means nothing to Spaceship, which follows a transfer by domain name. It marks that one was
        // started, which is what lets a failed one be taken over by the organization.
        $this->domain->transfer_id = $this->domain->id;

        try {
            $contact_id = (new Contacts)->save(ContactDetails::fromOrganization($this->domain->organization));
            $operation_id = (new Domains)->transfer($this->domain->name, $epp_code, ['registrant' => $contact_id], 'high');
        } catch (DomainRegistrationException $e) {
            if ($e instanceof RegistrarUnavailableException && $this->mayHaveHappened($e)) {
                // It may have started: the scheduled job asks Spaceship
                $this->remember('transfer');
            } else {
                $this->domain->status = 'deactivated';
                $this->domain->status_description = $e->getMessage();
                $this->domain->registrar_operation = null;
                $this->domain->save();
            }

            throw $e;
        }

        $this->domain->status = 'transferring';
        $this->remember('transfer', ['id' => $operation_id]);
    }

    public function renew(int $years): array
    {
        $price = $this->pricing()->renewPrice($years);

        return $this->buy('renew', $price, fn (string $expires) => (new Domains)->renew($this->domain->name, $years, $expires));
    }

    public function maxRenewalYears(): int
    {
        $max_years = $this->domain->tld->max_renew_years ?: PricingInterface::MAX_YEARS;
        $years_left = $this->domain->expires_at ? Carbon::now()->diffInYears(Carbon::parse($this->domain->expires_at)) : 0;

        return (int) ($max_years - floor(max(0, $years_left)));
    }

    public function reactivate(): array
    {
        $price = $this->pricing()->reactivatePrice();

        return $this->buy('restore', $price, fn () => (new Domains)->restore($this->domain->name));
    }

    /**
     * Spaceship adds and removes records one by one, so what the control panel no longer wants has to be taken
     * out of the zone before the rest is saved.
     */
    public function updateDNS(): void
    {
        $wanted = ZoneRecords::for($this->domain);
        $wanted_keys = array_flip(array_map(ZoneRecords::key(...), $wanted));

        $dns = new DnsRecords;
        $stale = collect($dns->list($this->domain->name))
            // Not the records Spaceship's own products put there
            ->filter(fn ($record) => ($record['group']['type'] ?? null) === 'custom'
                && in_array($record['type'], ZoneRecords::MANAGED_TYPES)
                && ! isset($wanted_keys[ZoneRecords::key($record)]))
            ->map(fn ($record) => collect($record)->except(['group', 'ttl'])->all())
            ->values()
            ->all();

        $dns->delete($this->domain->name, $stale);
        $dns->save($this->domain->name, $wanted);
    }

    public function hasDnsRecords(): bool
    {
        return count(ZoneRecords::for($this->domain)) > 0;
    }

    public function pricing()
    {
        return new PricingInterface($this->domain->tld, $this->domain->name);
    }

    public function extendedAttributes(array $attributes): ?array
    {
        if ($this->domain->tld->name !== 'ca') {
            return null;
        }

        $legal_types = ['CCO', 'CCT', 'RES', 'GOV', 'EDU', 'ASS', 'HOP', 'PRT', 'TDM', 'TRD', 'PLT', 'LAM', 'TRS', 'ABO', 'INB', 'LGR', 'OMK', 'MAJ'];
        $legal_type = $attributes['cira_legal_type'] ?? null;
        $language = $attributes['cira_language'] ?? null;

        if (! in_array($legal_type, $legal_types) || ! in_array($language, ['en', 'fr'])) {
            return null;
        }

        return [
            'type' => 'ca',
            'agreementValue' => true,
            'language' => strtoupper($language),
            'registrantCiraCategory' => $legal_type,
        ];
    }

    /**
     * Renews or restores. Returns the price only once Spaceship says it is done, because the caller invoices it.
     *
     * @param  Closure(string): string  $send  Given the current expiration date, returns the operation id
     *
     * @throws RegistrarOperationPendingException when it is still going on; the scheduled job invoices it later
     */
    private function buy(string $type, float $price, Closure $send): array
    {
        if ($this->domain->registrar_operation) {
            throw new RegistrarOperationPendingException(__('organization.domain.pending', ['domain' => $this->domain->name]));
        }

        $expires = (new Domains)->info($this->domain->name)['expirationDate'];
        // Recorded before asking, so a request that is never answered is not lost track of
        $this->remember($type, ['price' => $price, 'expires' => $expires]);

        try {
            $operation_id = $send($expires);
        } catch (DomainRegistrationException $e) {
            if ($e instanceof RegistrarUnavailableException && $this->mayHaveHappened($e)) {
                throw new RegistrarOperationPendingException(__('organization.domain.pending', ['domain' => $this->domain->name]));
            }

            $this->forget();

            throw $e;
        }

        $this->remember($type, ['id' => $operation_id] + $this->domain->registrar_operation);

        $status = (new AsyncOperations)->await($operation_id);

        if ($status === AsyncOperations::PENDING) {
            throw new RegistrarOperationPendingException(__('organization.domain.pending', ['domain' => $this->domain->name]));
        }

        $this->forget();

        if ($status !== AsyncOperations::SUCCESS) {
            $failed = $type === 'renew' ? 'renewal_failed' : 'reactivation_failed';

            throw new DomainRegistrationException(__("organization.domain.denied.$failed", ['domain' => $this->domain->name]));
        }

        $this->refreshDates();

        return ['price' => $price];
    }

    // What the domain's dates are now. Not being able to read them does not undo what was bought.
    public function refreshDates(): void
    {
        try {
            $info = (new Domains)->info($this->domain->name);
        } catch (DomainRegistrationException $e) {
            report($e);

            return;
        }

        $this->domain->expires_at = Carbon::parse($info['expirationDate'])->toDateTimeString();
        $this->domain->registered_at = Carbon::parse($info['registrationDate'])->toDateTimeString();
        $this->domain->status = 'active';
        $this->domain->save();
    }

    // No answer, or a server error: unlike a refusal, the request may still have been carried out
    private function mayHaveHappened(RegistrarUnavailableException $e): bool
    {
        return $e->getCode() === 0 || $e->getCode() >= 500;
    }

    private function remember(string $type, array $values = []): void
    {
        $this->domain->registrar_operation = ['type' => $type] + $values + ['id' => null, 'started_at' => now()->toIso8601String()];
        $this->domain->save();
    }

    private function forget(): void
    {
        $this->domain->registrar_operation = null;
        $this->domain->save();
    }
}
