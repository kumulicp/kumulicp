<?php

namespace App;

use App\Enums\DeactivationReason;
use App\Jobs\Accounts\UpdateOrganization;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Settings as SettingsFacade;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Laravel\Cashier\Billable;

use function Illuminate\Events\queueable;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $status
 * @property string|null $email
 * @property string|null $contact_email
 * @property string|null $contact_phone_number
 * @property string|null $street
 * @property string|null $zipcode
 * @property string|null $city
 * @property string|null $state
 * @property string|null $country
 * @property string|null $secretpw
 * @property string|null $api_token
 * @property string|null $stripe_id
 * @property string|null $billing_currency
 * @property array|null $settings
 * @property string|null $default_locale
 * @property Carbon|null $deactivate_at
 * @property Carbon|null $deletion_scheduled_at
 * @property string|null $deactivation_reason
 * @property string|null $deactivation_reason_note
 * @property int|null $primary_domain_id
 * @property int|null $plan_id
 * @property int|null $primary_contact_id
 * @property int|null $account_test_id
 * @property int|null $parent_organization_id
 * @property-read Collection<int, OrgDomain> $domains
 * @property-read Collection<int, OrgSubdomain> $subdomains
 * @property-read Collection<int, OrgBackup> $backups
 * @property-read OrgDomain|null $primary_domain
 * @property-read Collection<int, EmailForwarder> $email_forwarders
 * @property-read Plan|null $plan
 * @property-read Collection<int, OrgServer> $servers
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, Log> $logs
 * @property-read Collection<int, Application> $applications
 * @property-read Collection<int, AppInstance> $app_instances
 * @property-read Collection<int, AdditionalStorage> $additional_storage
 * @property-read Collection<int, Task> $tasks
 * @property-read User|null $primary_contact
 * @property-read Collection<int, NewUserCode> $new_user_codes
 * @property-read AccountTest|null $account_test
 * @property-read Organization|null $parent_organization
 * @property-read Collection<int, Organization> $suborganizations
 * @property-read Collection<int, SuborgUser> $suborg_users
 * @property-read Collection<int, Group> $groups
 */
class Organization extends Model
{
    use Billable, HasFactory;

    /**
     * The organization that owns the example instances apps show Helm values
     * from before they have an instance of their own.
     */
    public const TYPE_EXAMPLE = 'example';

    protected $table = 'organizations';

    protected $hidden = [
        'secretpw',
        'api_token',
    ];

    protected $casts = [
        'secretpw' => 'encrypted',
        'api_token' => 'hashed',
        'settings' => 'array',
        'deactivate_at' => 'date',
        'deletion_scheduled_at' => 'datetime',
    ];

    public function billingCurrency(): string
    {
        return $this->billing_currency ?: SettingsFacade::get('default_currency', 'USD');
    }

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        // Every organization always has a default language, inherited from the
        // control panel setting (which itself falls back to APP_LOCALE).
        static::creating(function ($organization) {
            $organization->default_locale = $organization->default_locale ?: static::systemDefaultLocale();
        });

        static::updated(queueable(function ($organization) {
            if ($organization->stripe_id) {
                $organization->syncStripeCustomerDetails();
            }
        }));
    }

    /**
     * The language new organizations start with: the control panel setting,
     * falling back to the APP_LOCALE environment value.
     */
    public static function systemDefaultLocale(): string
    {
        return SettingsFacade::get('default_locale') ?: (config('app.locale') ?: 'en');
    }

    public function domains()
    {
        return $this->hasMany('App\OrgDomain', 'organization_id');
    }

    public function subdomains()
    {
        return $this->hasMany('App\OrgSubdomain', 'organization_id');
    }

    public function backups()
    {
        return $this->hasMany('App\OrgBackup', 'organization_id');
    }

    public function primary_domain()
    {
        return $this->belongsTo('\App\OrgDomain', 'primary_domain_id');
    }

    public function email_forwarders()
    {
        return $this->hasMany('App\EmailForwarder', 'organization_id');
    }

    public function plan()
    {
        return $this->belongsTo('App\Plan', 'plan_id');
    }

    public function servers()
    {
        return $this->hasMany('App\OrgServer', 'organization_id');
    }

    public function users()
    {
        return $this->hasMany('App\User', 'organization_id');
    }

    public function logs()
    {
        return $this->hasMany('App\Log', 'organization_id');
    }

    public function applications()
    {
        return $this->belongsToMany('App\Application', 'app_instances', 'organization_id', 'application_id');
    }

    /**
     * @return HasMany<AppInstance, $this>
     */
    public function app_instances(): HasMany
    {
        return $this->hasMany('App\AppInstance', 'organization_id');
    }

    public function additional_storage()
    {
        return $this->hasMany('App\AdditionalStorage', 'organization_id');
    }

    public function tasks()
    {
        return $this->hasMany('App\Task', 'organization_id');
    }

    public function primary_contact()
    {
        return $this->belongsTo('App\User', 'primary_contact_id');
    }

    public function new_user_codes()
    {
        return $this->hasMany('App\NewUserCode', 'organization_id');
    }

    public function account_test()
    {
        return $this->belongsTo('App\AccountTest', 'account_test_id');
    }

    public function parent_organization()
    {
        return $this->belongsTo('App\Organization', 'parent_organization_id');
    }

    public function suborganizations()
    {
        return $this->hasMany('App\Organization', 'parent_organization_id');
    }

    public function suborg_users()
    {
        return $this->hasMany('App\SuborgUser', 'organization_id');
    }

    public function groups()
    {
        return $this->hasMany(Group::class);
    }

    public static function account()
    {
        if (Auth::user() !== null) {
            if (Auth::user() instanceof Organization) {
                return Auth::user();
            } else {
                return Auth::user()->organization;
            }
        }

        return null;
    }

    public function main_domains()
    {
        return $this->domains()->active()->whereNull('parent_domain_id')->orWhere('parent_domain_id', 0)->get();
    }

    public function admins()
    {
        return AccountManager::account($this)->users()->orgAdmins();
    }

    public function active_apps()
    {
        return AppInstance::where('organization_id', $this->id)->where('status', 'active')
            ->with('application', 'version')
            ->get();
    }

    public function allOrganizationIds()
    {
        $ids = [$this->id];

        foreach ($this->suborganizations as $suborg) {
            $ids[] = $suborg->id;
        }

        return $ids;
    }

    public function allAppsIncludingChildren()
    {
        $suborg_apps = [];
        foreach ($this->suborganizations()->with('app_instances')->get() as $suborg) {
            foreach ($suborg->app_instances as $app) {
                $suborg_apps[] = $app;
            }
        }

        return $this->app_instances->merge($suborg_apps);
    }

    public function activeAppsIncludingChildren()
    {
        $suborg_apps = [];
        foreach ($this->suborganizations()->with('app_instances')->get() as $suborg) {
            foreach ($suborg->app_instances()->active()->get() as $app) {
                $suborg_apps[] = $app;
            }
        }

        return $this->app_instances->merge($suborg_apps);
    }

    public function appByName($app)
    {
        $application = Application::where('slug', $app)->first();

        return $application ? AppInstance::where('organization_id', $this->id)
            ->where('application_id', $application->id)
            ->first() : null;
    }

    public function countEntity(string $entity)
    {
        $method = 'count'.ucfirst($entity);

        return $this->$method();
    }

    public function countApplication()
    {
        return $this->app_instances()->active()->count();
    }

    public function countStorage()
    {
        return $this->additional_storage->count();
    }

    public function countEmail()
    {
        return 0;
    }

    public function countForwarder()
    {
        return 0;
    }

    public function activeAppFamilies()
    {
        $select_apps = [];

        foreach ($this->activeAppsIncludingChildren() as $app) {
            if (! $app->parent_id) {
                $select_apps[] = $app;
            }
        }

        return $select_apps;
    }

    public function stripeName()
    {
        return $this->name;
    }

    public function stripeEmail()
    {
        return $this->contact_email;
    }

    public function stripePhone()
    {
        return $this->contact_phone_number;
    }

    public function stripeAddress()
    {
        $address = [
            'line1' => $this->street,
            'postal_code' => $this->zipcode,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
        ];

        return $address;
    }

    public function notifyAdmins($notification)
    {
        $admins = $this->admins();

        foreach ($admins as $admin) {
            $admin->notify($notification);
        }
    }

    public function setting($setting)
    {
        return Arr::get($this->settings, $setting);
    }

    public function selfRegistrationApps()
    {
        return $this->app_instances->filter(fn ($app) => $app->selfRegistrationEnabled());
    }

    /**
     * What registering gives access to, for the people deciding whether to: each app by the name the
     * organization gave it, with what it is and the slug its logo is found by.
     *
     * @return array<int, array{name: string, slug: string, description: string|null}>
     */
    public function selfRegistrationAppSummaries(): array
    {
        return $this->selfRegistrationApps()
            ->map(fn (AppInstance $app) => Arr::only($app->selfRegistrationSummary(), ['name', 'slug', 'description']))
            ->values()
            ->all();
    }

    /**
     * What the registration link would hand out, for the administrators deciding whether to switch it on for
     * $app: every app it already hands out, plus $app, each with the roles a registrant is put in. The page
     * leaves $app out again while its switch is off.
     *
     * @return array<int, array{id: int, name: string, slug: string, description: string|null, roles: array<int, array{name: string, description: string|null}>}>
     */
    public function selfRegistrationAccess(AppInstance $app): array
    {
        return $this->app_instances
            ->filter(fn (AppInstance $instance) => $instance->id === $app->id
                ? $instance->canEnableSelfRegistration()
                : $instance->selfRegistrationEnabled())
            ->map(fn (AppInstance $instance) => $instance->selfRegistrationSummary())
            ->values()
            ->all();
    }

    public function hasSelfRegistrationEnabled(): bool
    {
        return $this->selfRegistrationApps()->isNotEmpty();
    }

    public function updateSetting($setting, $value)
    {
        $settings = $this->settings ?? [];

        Arr::set($settings, $setting, $value);

        $this->settings = $settings;
    }

    public function reactivate()
    {
        $this->status = 'active';
        // Quiet: this only touches an internal status flag, not any of the
        // contact/profile fields synced to Stripe — no need to trigger the
        // customer-detail sync on every activate/deactivate call.
        $this->deactivation_reason = null;
        $this->deactivation_reason_note = null;
        $this->saveQuietly();

        UpdateOrganization::dispatch($this);
    }

    public function deactivate()
    {
        $this->status = 'deactivated';
        $this->saveQuietly();

        UpdateOrganization::dispatch($this);
    }

    /**
     * Why the organization was deactivated, in words: the admin's own text for
     * a custom reason, the reason's name otherwise.
     */
    public function deactivationReasonText(): ?string
    {
        $reason = DeactivationReason::tryFrom((string) $this->deactivation_reason);

        if (! $reason) {
            return null;
        }

        return $reason === DeactivationReason::CUSTOM
            ? ($this->deactivation_reason_note ?: $reason->label())
            : $reason->label();
    }

    public function scopeNotDeactivated(Builder $query)
    {
        return $query->where('status', '!=', 'deactivated');
    }

    /**
     * Leave out the throwaway organizations created for tests, and the one
     * that owns an app's example instance (see ExampleAppInstance).
     */
    public function scopeNotTest(Builder $query)
    {
        return $query->where('organizations.type', '!=', self::TYPE_EXAMPLE)
            ->where(function (Builder $query) {
                $query->whereNull('organizations.account_test_id')->orWhere('organizations.account_test_id', 0);
            });
    }

    /**
     * Whether this is a throwaway organization created for a test, or the one
     * that owns example instances.
     */
    public function isTest(): bool
    {
        return ! empty($this->account_test_id) || $this->type === self::TYPE_EXAMPLE;
    }
}
