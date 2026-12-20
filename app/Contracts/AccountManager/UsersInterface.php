<?php

namespace App\Contracts\AccountManager;

use App\AppInstance;
use App\AppRole;
use App\Support\Billing\InvoiceDelivery;
use App\User;

interface UsersInterface
{
    public function add($input);

    public function find($user);

    public function findEmail($user_email);

    public function orgAdmins();

    public function billingManagers();

    public function standardUsers();

    public function basicUsers();

    public function appUsers(AppInstance $app_instance);

    /**
     * Who holds which roles on an app instance, in one lookup however many users there are.
     *
     * @return array<string, array<int, AppRole>> The roles of each user with any, by lowercase username
     */
    public function appRoleAssignments(AppInstance $app_instance): array;

    public function appStandardUsers(AppInstance $app_instance);

    public function appBasicUsers(AppInstance $app_instance);

    /**
     * Email an invoice to the organization's billing managers.
     *
     * Must not report success it cannot vouch for: the returned delivery says
     * who was reached and who was not, and callers record an invoice as sent
     * only from that.
     *
     * @param  string  $type  'subscription' (sent now) or 'custom' (queued)
     */
    public function notifyBillingManagers($invoice, string $type = 'subscription', ?string $description = '', ?string $price = ''): InvoiceDelivery;

    public function get(User $user);

    public function collect();
}
