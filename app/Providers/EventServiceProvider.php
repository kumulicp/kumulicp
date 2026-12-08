<?php

namespace App\Providers;

use App\Events\AppInstanceSubscriptionChanged;
use App\Events\Apps\AppInstanceDomainChanged;
use App\Events\Domains\DomainDeleted;
use App\Events\Mailboxes\MailboxDeactivated;
use App\Events\OrganizationCreated;
use App\Events\OrganizationRegistered;
use App\Events\Users\DeletingUser;
use App\Events\Users\UserCreated;
use App\Events\Users\UserDeleted;
use App\Events\Users\UserPermissionsUpdated;
use App\Events\Users\UserStorageUpdated;
use App\Events\Users\UserUpdated;
use App\Integrations\Applications\Nextcloud\Actions\NextcloudUpdateGroupFolderStorageQuota;
use App\Integrations\ServerManagers\Rancher\Listeners\UpdateIngressMiddleware;
use App\Integrations\SSO\Authentik\Listeners\SyncLDAP;
use App\Integrations\SSO\Authentik\Listeners\UpdateAppInfo;
use App\Jobs\Users\UpdateUserStorage;
use App\Listeners\NotifyCpAdminOfNewOrganization;
use App\Listeners\SendEmailVerificationNotification;
use App\Listeners\SweepTicketAssignees;
use Illuminate\Support\Facades\Event;
use App\Listeners\ClearMailboxAliases;
use App\Listeners\ScanVolumeSizes;
use App\Listeners\StoreRecoveryEmail;
use Illuminate\Support\ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        Event::listen(UserPermissionsUpdated::class, SyncLDAP::class);
        Event::listen(DeletingUser::class, SyncLDAP::class);
        Event::listen(UserCreated::class, SyncLDAP::class);
        Event::listen(UserCreated::class, StoreRecoveryEmail::class);
        Event::listen(MailboxDeactivated::class, ClearMailboxAliases::class);
        Event::listen(UserUpdated::class, SyncLDAP::class);
        Event::listen(UserDeleted::class, SyncLDAP::class);
        Event::listen(UserStorageUpdated::class, UpdateUserStorage::class);

        // The users of an app are part of the storage it is given
        Event::listen(UserCreated::class, ScanVolumeSizes::class);
        Event::listen(UserPermissionsUpdated::class, ScanVolumeSizes::class);
        Event::listen(UserDeleted::class, ScanVolumeSizes::class);

        Event::listen(AppInstanceSubscriptionChanged::class, NextcloudUpdateGroupFolderStorageQuota::class);

        Event::listen(AppInstanceDomainChanged::class, UpdateAppInfo::class);

        Event::listen(DomainDeleted::class, UpdateIngressMiddleware::class);

        Event::listen(OrganizationCreated::class, NotifyCpAdminOfNewOrganization::class);

        Event::listen(OrganizationRegistered::class, SendEmailVerificationNotification::class);

        Event::listen(UserDeleted::class, SweepTicketAssignees::class);
    }
}
