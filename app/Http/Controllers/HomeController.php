<?php

namespace App\Http\Controllers;

use App\Announcement;
use App\Enums\AccessType;
use App\Integrations\Applications\Nextcloud\API\GroupFolders;
use App\OrgUserRegistration;
use App\Support\ByteConversion;
use App\Support\Facades\Organization;
use App\Support\Facades\Settings;
use App\Support\Facades\Subscription;
use App\Support\Facades\Tenancy;
use App\Support\GettingStarted;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Show the application dashboard.
     *
     * @return Response|RedirectResponse
     */
    public function index()
    {
        $o = Organization::account()->slug;
        $date = new Carbon;
        $converter = new ByteConversion;
        // Announcements are how a hosting provider talks to its organizations
        $announcements = Tenancy::isMulti() ? Announcement::latest()->limit(5)->get() : collect();

        $folder_groups = null;
        $nextcloud = Organization::appByName('nextcloud');
        if ($nextcloud?->status === 'active') {
            try {
                $nextcloud_groups = (new GroupFolders($nextcloud))->all();

                foreach ($nextcloud_groups as $group) {
                    $folder_groups[] = [
                        'label' => (string) $group->mount_point,
                        'size' => $converter($group->size, 'b', 'gb'),
                        'quota' => $converter($group->quota, 'b', 'gb'),
                        'unit' => 'GB',
                    ];
                }
            } catch (\Throwable) {
                //
            }
        }

        $info_blocks = [];
        $count_users = Organization::countStandard();
        $info_blocks[] = [
            'label' => Str::plural('User', $count_users),
            'value' => $count_users,
        ];
        if (Subscription::base()->isBasicUsersEnabled()) {
            $count_basic = Organization::countBasic();
            $info_blocks[] = [
                'label' => Str::plural(Subscription::base()->accessTypeLabel(AccessType::BASIC), $count_basic),
                'value' => $count_basic,
            ];
        }

        $count_groups = Organization::countGroups();
        $info_blocks[] = [
            'label' => Str::plural('Group', $count_groups),
            'value' => $count_groups,
        ];

        $count_apps = Organization::countApplication();
        $info_blocks[] = [
            'label' => Str::plural('App', $count_apps),
            'value' => $count_apps,
        ];

        if ($count_email = Organization::countEmail()) {
            $info_blocks[] = [
                'label' => Str::plural('Email', $count_email),
                'value' => $count_email,
            ];
        }

        $plan = Organization::plan();

        // The admin of a single-organization install is walked through setting it up, until it is
        $getting_started = Tenancy::isSingle() && Gate::allows('admin') ? new GettingStarted(Organization::account()) : null;

        return inertia('Organization/Dashboard/AccountDashboard', [
            'getting_started' => $getting_started && ! $getting_started->isComplete() ? $getting_started->steps() : null,
            'welcome_page' => $this->welcomePage(),
            'trial_plan' => Tenancy::isMulti() && $plan ? $plan->type == 'trial' : false,
            'info_blocks' => $info_blocks,
            'pending_registrations' => $this->pendingRegistrations(),
            'nextcloud_folders' => $folder_groups,
            'announcements' => $announcements->map(function ($announcement) {
                return [
                    'title' => $announcement->title,
                    'content' => $announcement->short_description,
                    'apps' => $announcement->affected_apps,
                    'link' => "/announcements/{$announcement->id}",
                ];
            }),
        ]);
    }

    /**
     * The welcome page used to be a page of its own, with a menu of its own. It is a card on the dashboard now.
     */
    public function welcome()
    {
        return redirect('/');
    }

    /**
     * The organization has read the welcome card, and is not shown it again.
     */
    public function dismissWelcome()
    {
        $organization = Organization::account();
        $organization->updateSetting('welcome_dismissed', true);
        $organization->save();

        return back();
    }

    /**
     * The welcome page the admin wrote, for an organization that has not yet chosen its plan or dismissed it.
     * Nothing when there is none to show.
     */
    private function welcomePage(): ?string
    {
        $organization = Organization::account();

        if ($organization->status !== 'new' || $organization->setting('welcome_dismissed')) {
            return null;
        }

        return Settings::get('welcome_page') ?: null;
    }

    /**
     * The people who registered and wait for an administrator to approve them, for the administrators
     * of an organization that asks for it. Nothing for anyone else, and nothing while there is none.
     *
     * @return array<int, array{id: int, name: string, email: string, username: string, submitted_at: string, approve_url: string, reject_url: string}>
     */
    private function pendingRegistrations(): array
    {
        if (! Tenancy::isMulti() || ! Gate::allows('admin')) {
            return [];
        }

        return OrgUserRegistration::awaitingApproval(Organization::account())
            ->get()
            ->map(fn (OrgUserRegistration $registration) => [
                'id' => $registration->id,
                'name' => trim($registration->details['first_name'].' '.$registration->details['last_name']),
                'email' => $registration->email,
                'username' => $registration->details['username'],
                'submitted_at' => $registration->submitted_at->diffForHumans(),
                'approve_url' => route('organization.registration.approve', ['registration' => $registration->id]),
                'reject_url' => route('organization.registration.reject', ['registration' => $registration->id]),
            ])
            ->all();
    }
}
