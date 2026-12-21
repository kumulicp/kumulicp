<?php

namespace App\Http\Controllers\Account\Web;

use App\Actions\Domains\DomainDelete;
use App\Actions\Domains\TransferDomainName;
use App\Actions\Email\AddEmailDomain;
use App\Actions\Organizations\InvoiceOrganization;
use App\Exceptions\ConnectionFailedException;
use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarOperationPendingException;
use App\Http\Controllers\Controller;
use App\Mail\DomainTransferRequest;
use App\Organization;
use App\OrgDomain;
use App\Services\Email\DomainReadiness;
use App\Support\Facades\Action;
use App\Support\Facades\Domain;
use App\Support\Facades\Email;
use App\Support\Facades\Settings;
use App\Tld;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use OffloadProject\Toggle\Facades\Toggle;

class Domains extends Controller
{
    public function index()
    {
        Gate::authorize('view-domains');

        $organization = auth()->user()->organization;
        $suborganizations = $organization->suborganizations()->with(['domains', 'domains.organization'])->get();

        $web_domains = OrgDomain::where(function ($query) use ($organization, $suborganizations) {
            $query->where('organization_id', $organization->id);
            foreach ($suborganizations as $suborg) {
                $query->orWhere('organization_id', $suborg->id);
            }
        })
            ->where('status', '!=', 'pending_registration')
            ->where('status', '!=', 'pending_transfer')
            ->with('organization')
            ->orderBy('name')
            ->paginate(15);

        return inertia('Organization/Settings/WebDomains/WebDomainsList', [
            'domains' => $web_domains->map(function ($domain) {
                $app_instance = $domain->app_instance;
                $app_instance_domain = ($app_instance && $app_instance->primary_domain_id != $domain->id) ? ' ('.$app_instance->domain().')' : '';

                return [
                    'id' => $domain->id,
                    'name' => $domain->name,
                    'status' => $domain->status,
                    'type' => $domain->type,
                    'registered' => $domain->registeredAt(),
                    'expires' => $domain->expiresAt(),
                    'email_status' => $domain->email_status,
                    'organization' => [
                        'id' => $domain->organization->id,
                        'name' => $domain->organization->name,
                    ],
                    'app' => $app_instance && (! $domain->organization->parent_organization_id || $domain->organization_id === $app_instance->organization_id) ? [
                        'id' => $app_instance->id,
                        'name' => $app_instance->application->name.$app_instance_domain,
                    ] : [],
                ];
            }),
            'suborganization_count' => count($suborganizations),
            'can' => [
                'add_domains' => Gate::allows('add-domains'),
                'connect_domains' => Gate::allows('connect-domains'),
                'register_domains' => Gate::allows('register-domains'),
                'transfer_domains' => Gate::allows('transfer-domains'),
            ],
            'meta' => [
                'total' => $web_domains->total(),
                'pages' => $web_domains->lastPage(),
                'page' => $web_domains->currentPage(),
            ],
            'breadcrumbs' => [
                [
                    'label' => 'Domains',
                ],
            ],
        ]);
    }

    public function edit(OrgDomain $domain)
    {
        Gate::authorize('edit-domain', $domain);

        $organization = auth()->user()->organization;

        $suborganizations = $organization->suborganizations;
        $organizations = collect([$organization])->merge($suborganizations);

        $active_app_families = $organization->activeAppFamilies();
        $app_instance_families = [];
        $all_app_instance_families = [];
        $all_app_instance_families[] = [
            'value' => 0,
            'text' => 'None',
        ];
        $redirect_app_found = false;

        foreach ($active_app_families as $family) {
            if ($family->id === $domain->app_instance_id) {
                $redirect_app_found = true;
            }
            $all_app_instance_families[] = [
                'value' => $family->id,
                'text' => $family->appNameIncludingChildApps().' ('.$family->domain().')',
            ];
        }

        if ($domain->app_instance && ! $redirect_app_found) {
            $all_app_instance_families[] = [
                'value' => $domain->app_instance_id,
                'text' => "Managed by {$domain->app_instance->organization->name}",
            ];
        }

        $email_ip = '';
        if ($email_server = $domain->email_server) {
            $email_ip = $email_server->server->ip;
        }

        // Renewal prices come from the registrar, so they only exist when the registrar feature is on.
        // They are kept with the TLD, so the page still loads when the registrar can't be reached: it just
        // has no prices to offer, and whatever needs the registrar is switched off until it answers again.
        $tld = Toggle::active('domain-registrar') ? $domain->tld : null;
        $max_renewal_years = null;
        $renewal_prices = [];
        $registrar_offline = false;
        if ($tld) {
            try {
                if (method_exists(Domain::registrar($domain), 'maxRenewalYears')) {
                    $max_renewal_years = Domain::registrar($domain)->maxRenewalYears();
                }

                $registrar = Domain::registrar($domain);
                $pricing = method_exists($registrar, 'pricing') ? $registrar->pricing() : Domain::registrar($tld)->pricing($tld, $domain->name);
                $renewal_prices = $this->renewalOptions($pricing->renewPrices(), $max_renewal_years);
                $registrar_offline = $pricing->isOffline();
            } catch (DomainRegistrationException $e) {
                report($e);
                $renewal_prices = [];
                $registrar_offline = true;
            }
        }

        return inertia('Organization/Settings/WebDomains/WebDomainsSettings', [
            'domain' => [
                'id' => $domain->id,
                'name' => $domain->name,
                'primary_app' => $domain->app_instance ? [
                    'id' => $domain->app_instance->id,
                    'name' => $domain->app_instance->application->slug,
                    'label' => $domain->app_instance->application->name,
                ] : [],
                'redirect_to' => $domain->app_instance ? $domain->app_instance->id : null,
                'email' => [
                    'status' => $domain->email_status,
                    // While it is being set up, before its DNS is switched here: who gets switched over and who has a secondary recovery email
                    'readiness' => $domain->emailIsBeingActivated() ? app(DomainReadiness::class)->for($domain) : null,
                ],
                'organization' => [
                    'id' => $domain->organization->id,
                    'name' => $domain->organization->name,
                ],
                'required_records' => $email_server ? Email::requiredDNSRecords($domain) : [],
                'type' => $domain->type,
                'dkim_public_key' => $domain->dkim_public_key,
                'actions' => [
                    'enable_email' => Gate::allows('enable-email-domain', $domain),
                    'renew' => ! $registrar_offline && Gate::allows('renew-domain', $domain),
                    'reactivate' => ! $registrar_offline && Gate::allows('reactivate-domain', $domain),
                    'self_manage' => Gate::allows('self-manage-domain', $domain),
                    'transfer_in' => ! $registrar_offline && Gate::allows('transfer-in-domain', $domain),
                    'request_transfer' => Gate::allows('request-domain-transfer', $domain),
                    'remove' => Gate::allows('remove-domain', $domain),
                ],
                'renewal_price' => $renewal_prices,
                'registrar_offline' => $registrar_offline,
                'can' => [
                ],
            ],
            // Asked for when the enable email dialog opens: the same report, before anything is turned on
            'enable_preview' => Inertia::optional(fn () => Gate::allows('enable-email-domain', $domain) ? app(DomainReadiness::class)->for($domain) : null),
            'subdomains' => $domain->subdomains->map(function ($subdomain) {
                return [
                    'id' => $subdomain->id,
                    'name' => $subdomain->name,
                    'app' => $subdomain->app_instance ? [
                        'id' => $subdomain->app_instance->id,
                        'name' => $subdomain->app_instance->label,
                    ] : null,
                    'ttl' => $subdomain->ttl,
                    'host' => $subdomain->host,
                    'value' => $subdomain->value,
                    'type' => $subdomain->type,
                    'status' => $subdomain->status,
                    'can' => [
                        'edit' => true,
                        'delete' => $subdomain->app_instance?->primary_domain_id !== $subdomain->id,
                    ],
                ];
            }),
            'organizations' => $organizations->map(function ($organization) {
                return [
                    'id' => $organization->id,
                    'name' => $organization->name,
                ];
            }),
            'all_app_instance_options' => $all_app_instance_families,
            'breadcrumbs' => [
                [
                    'url' => '/settings/domains',
                    'label' => 'Domains',
                ],
                [
                    'label' => $domain->name,
                ],
            ],
        ]);
    }

    /**
     * The renewal choices: one per number of years, with what each costs in total.
     */
    private function renewalOptions(array $prices, ?int $max_renewal_years): array
    {
        $year = 0;
        $total = 0;

        return collect($prices)->mapWithKeys(function ($price, int $key) use (&$year, &$total) {
            $total += $price;
            $year++;
            $year_string = Str::plural('year', $year);

            return [
                $key - 1 => [
                    'year' => $year,
                    'price' => $price,
                    'total' => $total,
                    'text' => "$year $year_string (\$$total)",
                ],
            ];
        })->filter(function ($value) use ($max_renewal_years) {
            return $max_renewal_years === null || $value['year'] < $max_renewal_years;
        })->all();
    }

    /**
     * Back to the domain with a message, for an action that needed the registrar when it couldn't be reached.
     */
    private function registrarUnavailable(OrgDomain $domain, \Throwable $e)
    {
        report($e);

        return redirect('/settings/domains/'.$domain->name)->with('error', __('organization.domain.denied.registrar_unavailable'));
    }

    public function update(Request $request, OrgDomain $domain)
    {
        Gate::authorize('edit-domain', $domain);

        $organization = auth()->user()->organization;

        $validated = $request->validate([
            'organization' => [
                function (string $attribute, mixed $value, \Closure $fail) use ($domain) {
                    if ($organization = Organization::find($value)) {
                        return $domain->belongsToOrganization($organization);
                    }

                    return $fail('This organization doesn\'t exist');
                },
            ],
        ]);
        if ($validated['organization'] !== $domain->organization_id) {
            $domain->organization()->associate(Organization::find($validated['organization']))->save();
        }

        return redirect('/settings/domains')->with('success', __('organization.domain.updating'));
    }

    public function renew(Request $request, OrgDomain $domain)
    {
        Gate::authorize('renew-domain', $domain);

        try {
            $max_renewal_years = Domain::registrar($domain)->maxRenewalYears();
        } catch (DomainRegistrationException|ConnectionException|ConnectionFailedException $e) {
            return $this->registrarUnavailable($domain, $e);
        }

        $validated = $request->validate([
            'years' => "required|min:1|max:$max_renewal_years|integer",
        ]);

        $organization = auth()->user()->organization;

        // Nothing is invoiced unless the registrar did the renewal
        try {
            $registrar = Domain::registrar($domain)->renew($validated['years']);
        } catch (RegistrarOperationPendingException $e) {
            return redirect('/settings/domains')->with('success', $e->getMessage());
        } catch (DomainRegistrationException|ConnectionException|ConnectionFailedException $e) {
            return $this->registrarUnavailable($domain, $e);
        }

        Action::execute(new InvoiceOrganization($organization, __('organization.domain.invoice.renewal', ['domain' => $domain->name]), $registrar['price']));

        return redirect('/settings/domains')->with('success', __('organization.domain.renewed', ['domain' => $domain->name]));
    }

    public function reactivate(Request $request, OrgDomain $domain)
    {
        Gate::authorize('reactivate-domain', $domain);

        $validate = $request->validate([
            'years' => 'required|numeric|min:1|max:10',
        ]);

        $organization = auth()->user()->organization;

        try {
            $registrar = Domain::registrar($domain)->reactivate();
        } catch (RegistrarOperationPendingException $e) {
            return redirect('/settings/domains')->with('success', $e->getMessage());
        } catch (DomainRegistrationException|ConnectionException|ConnectionFailedException $e) {
            return $this->registrarUnavailable($domain, $e);
        }

        Action::execute(new InvoiceOrganization($organization, __('organization.domain.invoice.reactivation'), $registrar['price']));

        return redirect('/settings/domains')->with('success', __('organization.domain.reactivated', ['domain' => $domain->name]));

    }

    public function self_manage(Request $request, OrgDomain $domain)
    {
        Gate::authorize('self-manage-domain', $domain);

        $domain->transfer_id = null;
        $domain->status = 'active';
        $domain->transferred_at = null;
        $domain->status_id = null;
        $domain->source = 'organization';
        $domain->type = 'connection';
        $domain->save();

        return redirect('/settings/domains')->with('success', __('organization.domain.self_managed', ['domain' => $domain->name]));
    }

    public function remove(Request $request, OrgDomain $domain)
    {
        Gate::authorize('remove-domain', $domain);

        $organization = auth()->user()->organization;

        $task = Action::execute(new DomainDelete($organization, $domain));

        $domain->status = 'removing';
        $domain->save();

        return redirect('/settings/domains')->with('success', __('organization.domain.removed', ['domain' => $domain->name]));
    }

    public function enable_email(OrgDomain $domain)
    {
        Gate::authorize('enable-email-domain', $domain);

        $organization = auth()->user()->organization;

        $task = Action::execute(new AddEmailDomain($organization, $domain));

        return redirect('/settings/domains/'.$domain->name)->with('success', __('organization.domain.enable_email', ['domain' => $domain->name]))->with('reset_menu', true);
    }

    public function request_transfer(OrgDomain $domain)
    {
        Gate::authorize('request-domain-transfer', $domain);

        $organization = auth()->user()->organization;
        $support_email = Settings::get('support_email');
        if ($support_email) {
            Mail::to($support_email)->send(new DomainTransferRequest($organization, auth()->user(), $domain));
        }

        return redirect('/settings/domains')->with('success', __('organization.domain.request_transfer'));
    }

    public function transfer_in(Request $request, OrgDomain $domain)
    {
        Gate::authorize('transfer-in-domain', $domain);

        $validated = $request->validate([
            'epp_code' => 'required|string|max:20',
        ]);

        $organization = auth()->user()->organization;
        $domain_tld = Domain::getTld($domain->name);

        $tld = Tld::where('name', $domain_tld)->first();

        // The price is needed before the domain is marked as transferring, so a registrar that can't be
        // reached leaves it as it was
        try {
            $registrar_price = Domain::registrar($tld)->pricing($tld, $domain->name);
            $transfer_price = $registrar_price->transferPrice(1);
        } catch (DomainRegistrationException|ConnectionException|ConnectionFailedException $e) {
            return $this->registrarUnavailable($domain, $e);
        }

        $domain->status = 'transferring';
        $domain->save();

        Action::execute(new TransferDomainName($organization, $domain, $validated['epp_code'], $transfer_price));

        // Charge organization for domain name
        $stripeCharge = $organization->invoiceFor(__('organization.domain.invoice.transfer', ['domain' => $domain->name]), (int) number_format($transfer_price, 2, '', ''));

        return redirect('/settings/domains')->with('success', __('organization.domain.transferring', ['domain' => $domain->name]));
    }
}
