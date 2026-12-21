<?php

namespace App\Integrations\Registrars\Spaceship\Jobs;

use App\Actions\Domains\UpdateDnsRecords;
use App\Actions\Organizations\InvoiceOrganization;
use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarUnavailableException;
use App\Integrations\Registrars\Spaceship\API\AsyncOperations;
use App\Integrations\Registrars\Spaceship\API\Domains;
use App\Integrations\Registrars\Spaceship\Interfaces\DomainInterface;
use App\Notifications\DomainTransferred;
use App\Organization;
use App\OrgDomain;
use App\Support\Facades\Action;
use App\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Finishes what Spaceship had not finished when it was asked for: transfers, and renewals and restores that
 * took longer than a page load. Registrations are followed by their own task.
 */
class SyncPendingOperations
{
    // A newer renewal or restore may still be waited on by the request that started it, which invoices it itself
    private const REQUEST_MINUTES = 2;

    // After this long, a request Spaceship never answered and shows no sign of is taken as never made
    private const GIVE_UP_MINUTES = 60;

    public function __invoke(): void
    {
        $domains = OrgDomain::where('source', 'spaceship')->whereNotNull('registrar_operation')->get();

        foreach ($domains as $domain) {
            try {
                match ($domain->registrar_operation['type']) {
                    'transfer' => $this->transfer($domain),
                    'renew', 'restore' => $this->purchase($domain),
                    default => null,
                };
            } catch (RegistrarUnavailableException $e) {
                // Rate limited or down: the rest would fail the same way
                return;
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function transfer(OrgDomain $domain): void
    {
        $operation = $domain->registrar_operation;

        if ($operation['id'] && (new AsyncOperations)->find($operation['id']) === AsyncOperations::FAILED) {
            $this->transferFailed($domain);

            return;
        }

        try {
            $status = (new Domains)->transferStatus($domain->name)['status'];
        } catch (RegistrarUnavailableException $e) {
            throw $e;
        } catch (DomainRegistrationException $e) {
            // Spaceship knows of no transfer (yet)
            if ($e->getCode() === 404 && $this->isOlderThan($operation, self::GIVE_UP_MINUTES)) {
                $this->transferFailed($domain);
            }

            return;
        }

        if ($status === 'cancelled') {
            $this->transferFailed($domain);
        } elseif ($status === 'completed') {
            $this->transferCompleted($domain);
        }
    }

    private function transferCompleted(OrgDomain $domain): void
    {
        if (! $this->claim($domain)) {
            return;
        }

        $domain->status = 'active';
        $domain->status_description = null;
        $domain->transferred_at = now()->toDateTimeString();
        $domain->save();
        (new DomainInterface($domain))->refreshDates();

        Action::execute(new UpdateDnsRecords($domain->organization, $domain));

        $task = Task::where('action_slug', 'transfer_domain_name')
            ->where('custom_values->domain_id', $domain->id)
            ->latest('id')
            ->first();

        Action::execute(new InvoiceOrganization($domain->organization, __('actions.notify.domain_transfer_fee'), (float) ($task?->getValue('price') ?? 0)), $task);

        Organization::where('type', 'superaccount')->first()?->notifyAdmins(new DomainTransferred($domain));
    }

    private function transferFailed(OrgDomain $domain): void
    {
        $domain->status = 'deactivated';
        $domain->status_description = __('organization.domain.denied.transferring');
        $domain->registrar_operation = null;
        $domain->save();

        Log::critical("Spaceship did not transfer {$domain->name}", ['organization_id' => $domain->organization_id]);
    }

    private function purchase(OrgDomain $domain): void
    {
        $operation = $domain->registrar_operation;

        if (! $this->isOlderThan($operation, self::REQUEST_MINUTES)) {
            return;
        }

        $status = $operation['id'] ? (new AsyncOperations)->find($operation['id']) : null;

        if ($status === null) {
            // Never answered, or forgotten since, so see whether the domain changed
            $info = (new Domains)->info($domain->name);
            $done = $operation['type'] === 'renew'
                ? Carbon::parse($info['expirationDate'])->gt(Carbon::parse($operation['expires']))
                : $info['lifecycleStatus'] === 'registered';

            $status = match (true) {
                $done => AsyncOperations::SUCCESS,
                $this->isOlderThan($operation, self::GIVE_UP_MINUTES) => AsyncOperations::FAILED,
                default => AsyncOperations::PENDING,
            };
        }

        if ($status === AsyncOperations::PENDING || ! $this->claim($domain)) {
            return;
        }

        if ($status !== AsyncOperations::SUCCESS) {
            Log::critical("Spaceship did not {$operation['type']} {$domain->name}. Nothing was invoiced.", ['organization_id' => $domain->organization_id]);

            return;
        }

        (new DomainInterface($domain))->refreshDates();

        $description = $operation['type'] === 'renew'
            ? __('organization.domain.invoice.renewal', ['domain' => $domain->name])
            : __('organization.domain.invoice.reactivation', ['domain' => $domain->name]);

        Action::execute(new InvoiceOrganization($domain->organization, $description, (float) $operation['price']));
    }

    // Only one run may finish an operation, or it would be invoiced twice
    private function claim(OrgDomain $domain): bool
    {
        $claimed = OrgDomain::whereKey($domain->id)->whereNotNull('registrar_operation')->update(['registrar_operation' => null]) === 1;

        if ($claimed) {
            $domain->refresh();
        }

        return $claimed;
    }

    private function isOlderThan(array $operation, int $minutes): bool
    {
        return Carbon::parse($operation['started_at'])->addMinutes($minutes)->isPast();
    }
}
