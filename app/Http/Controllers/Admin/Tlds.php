<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainRegistrationException;
use App\Http\Controllers\Controller;
use App\Integrations\Registrars\Spaceship\API\Pricing;
use App\Integrations\Registrars\Spaceship\Interfaces\RegistrarInterface as SpaceshipRegistrar;
use App\Support\Facades\Domain;
use App\Tld;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class Tlds extends Controller
{
    public function index()
    {
        $tlds = Tld::paginate(20);

        return inertia()->render('Admin/Domains/TLDsList', [
            'tlds' => $tlds->map(function ($tld) {
                return [
                    'id' => $tld->id,
                    'name' => $tld->name,
                    'standard_price' => $tld->standard_price,
                    'registration_allowed' => ! $tld->registration_disabled,
                ];
            }),
            'meta' => [
                'total' => $tlds->total(),
                'pages' => $tlds->lastPage(),
                'page' => $tlds->currentPage(),
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/service/domains',
                    'label' => __('admin.domains.domains'),
                ],
                [
                    'label' => __('admin.domains.tlds.tlds'),
                ],
            ],
        ]);
    }

    public function refresh()
    {
        $organization = auth()->user()->organization;
        $registrar = Domain::registrar(config('domains.default')); // TODO: Need default registrar setting

        try {
            $tlds = $registrar->tldList();
        } catch (DomainRegistrationException $e) {
            return redirect('/admin/service/domains/tlds')->with('error', $e->getMessage());
        }

        foreach ($tlds as $tld) {
            $flight = Tld::updateOrCreate(
                [
                    'name' => $tld['name'],
                    'default_driver' => config('domains.default'),
                ],
                [
                    'non_real_time' => $tld['non_real_time'],
                    'min_register_years' => $tld['min_register_years'],
                    'max_register_years' => $tld['max_register_years'],
                    'min_renew_years' => $tld['min_renew_years'],
                    'max_renew_years' => $tld['max_renew_years'],
                    'min_transfer_years' => $tld['min_transfer_years'],
                    'max_transfer_years' => $tld['max_transfer_years'],
                    'is_api_registerable' => $tld['is_api_registerable'],
                    'is_api_renewable' => $tld['is_api_renewable'],
                    'is_api_transferable' => $tld['is_api_transferable'],
                    'is_epp_required' => $tld['is_epp_required'],
                    'is_disable_mod_contact' => $tld['is_disable_mod_contact'],
                    'is_disable_wgallot' => $tld['is_disable_wgallot'],
                    'type' => $tld['type'],
                    'is_supports_idn' => $tld['is_supports_idn'],
                    'supports_registrar_lock' => $tld['supports_registrar_lock'],
                    'add_grace_period_days' => $tld['add_grace_period_days'],
                    'whois_verification' => $tld['whois_verification'],
                    'provider_api_delete' => $tld['provider_api_delete'],
                ]
            );

        }

        return redirect('/admin/service/domains/tlds')->with('success', __('admin.domains.tlds.mass_updated'));
    }

    public function store(Request $request)
    {
        Gate::authorize('add-tld');

        $validated = $request->validate([
            'tld' => 'required|max:15|string|unique:tlds,name',
        ]);

        $tld = new Tld;
        $tld->default_driver = config('domains.default') ?? 'default';
        $tld->name = $validated['tld'];
        $tld->save();

        return redirect('/admin/service/domains/tlds/'.$tld->id)->with('success', __('admin.domains.tlds.added', ['tld' => $tld->name]));
    }

    public function show(Tld $tld)
    {
        return inertia()->render('Admin/Domains/TLDEdit', [
            'tld' => [
                'id' => $tld->id,
                'name' => $tld->name,
                'standard_price' => $tld->standard_price,
                'registration_allowed' => ! $tld->registration_disabled,
                'registrar' => $tld->default_driver,
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/service/domains',
                    'label' => __('admin.domains.domains'),
                ],
                [
                    'url' => '/admin/service/domains/tlds',
                    'label' => __('admin.domains.tlds.tdls'),
                ],
                [
                    'label' => $tld->name,
                ],
            ],
        ]);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'standard_price' => 'required|numeric|decimal:0,2',
            'registration_allowed' => 'required|boolean',
            'registrar' => ['sometimes', Rule::in(['namecheap', 'spaceship', 'default'])],
        ]);

        $tld = Tld::find($id);
        $tld->standard_price = $validated['standard_price'];
        $tld->registration_disabled = ! $validated['registration_allowed'];
        $tld->default_driver = $validated['registrar'] ?? $tld->default_driver;

        if ($tld->default_driver === 'spaceship') {
            try {
                $this->readSpaceshipOperations($tld);
            } catch (DomainRegistrationException $e) {
                return back()->withErrors(['registrar' => $e->getMessage()]);
            }
        }

        $tld->save();

        return redirect('/admin/service/domains/tlds')->with('success', __('admin.domains.tlds.updated', ['tld' => $tld->name]));

    }

    public function destroy($id)
    {
        $tld = Tld::where('id', $id)->delete();

        return redirect('/admin/service/domains/tlds/')->with('success', __('admin.domains.tld.deleted'));
    }

    // What can be sold on the TLD is what Spaceship has a price for
    private function readSpaceshipOperations(Tld $tld): void
    {
        foreach (SpaceshipRegistrar::tldAttributes((new Pricing)->tld($tld->name)) as $attribute => $value) {
            if (str_starts_with($attribute, 'is_api_')) {
                $tld->$attribute = $value;
            } elseif (str_ends_with($attribute, '_years')) {
                $tld->$attribute ??= $value;
            }
        }
    }
}
