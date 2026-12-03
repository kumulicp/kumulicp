<?php

namespace App\Contracts\ServerManager;

use App\OrgDomain;

interface EmailContract
{
    public function emailList(OrgDomain $domain);

    /**
     * @phpstan-impure
     */
    public function existsEmail(OrgDomain $domain, string $address);

    public function email(OrgDomain $domain, string $username);

    public function addEmail(OrgDomain $domain, string $name, string $username, string $password, ?string $type = null);

    public function updateEmail(OrgDomain $domain, string $name, string $username, string $password, ?string $type = null);

    public function deleteEmail(OrgDomain $domain, string $username);

    /**
     * Forwarders are not part of this contract: the panel keeps them (ForwarderService) and the
     * mail server applies them from the ForwarderChanged and ForwarderRemoved events. A driver
     * that cannot forward says so with a static `supportsForwarders(): bool` (see
     * ServerInterfaceService::supportsForwarders); one that does not say is assumed to.
     */
    public function createDkimKey(OrgDomain $domain);

    public function dkimKey(OrgDomain $domain, string $job_id);
}
