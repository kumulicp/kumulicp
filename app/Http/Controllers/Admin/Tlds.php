<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Registrars\Spaceship\Interfaces\PricingInterface;
use App\Support\Facades\Domain;
use App\Tld;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class Tlds extends Controller
{
    // The yearly prices an administrator sets for a registrar with no price API
    private const PRICES = ['register', 'renew', 'transfer', 'restore'];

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
        $tlds = $registrar->tldList();

        if (! $tlds) {
            return redirect('/admin/service/domains/tlds')->with('error', __('admin.domains.tlds.no_list'));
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
                'prices' => collect(self::PRICES)->mapWithKeys(fn ($price) => [$price => $tld->manual_prices[$price] ?? null]),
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
            'prices' => ['sometimes', 'array:'.implode(',', self::PRICES)],
            'prices.*' => 'nullable|numeric|decimal:0,2|min:0.01|max:999999',
        ]);

        $tld = Tld::find($id);
        $tld->standard_price = $validated['standard_price'];
        $tld->registration_disabled = ! $validated['registration_allowed'];
        $tld->default_driver = $validated['registrar'] ?? $tld->default_driver;

        if ($tld->default_driver === 'spaceship') {
            $this->setManualPrices($tld, $validated['prices'] ?? $tld->manual_prices ?? []);
        }

        $tld->save();

        return redirect('/admin/service/domains/tlds')->with('success', __('admin.domains.tlds.updated', ['tld' => $tld->name]));

    }

    public function destroy($id)
    {
        $tld = Tld::where('id', $id)->delete();

        return redirect('/admin/service/domains/tlds/')->with('success', __('admin.domains.tld.deleted'));
    }

    // Spaceship's API describes no TLDs, so what can be sold is what has a price
    private function setManualPrices(Tld $tld, array $prices): void
    {
        $prices = array_map('floatval', array_filter($prices));

        $tld->manual_prices = $prices;
        $tld->is_api_registerable = isset($prices['register']);
        $tld->is_api_renewable = isset($prices['renew']);
        $tld->is_api_transferable = isset($prices['transfer']);
        $tld->min_register_years ??= 1;
        $tld->max_register_years ??= PricingInterface::MAX_YEARS;
        $tld->min_renew_years ??= 1;
        $tld->max_renew_years ??= PricingInterface::MAX_YEARS;
        $tld->min_transfer_years ??= 1;
        $tld->max_transfer_years ??= 1;
    }
}
