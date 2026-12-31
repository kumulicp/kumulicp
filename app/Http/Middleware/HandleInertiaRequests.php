<?php

namespace App\Http\Middleware;

use App\Organization;
use App\Services\Email\RecoveryEmailService;
use App\Services\Organization\OrganizationFilter;
use App\Support\Billing\BillingSyncState;
use App\Support\Facades\FastCache;
use App\Support\Facades\Menu;
use App\Support\Facades\Settings;
use App\Support\Facades\Tenancy;
use App\Support\FeatureFlags;
use App\Support\SharedAppContext;
use App\Support\SingleOrganizationTerms;
use App\Updates\PendingUpdates;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;
use OffloadProject\Toggle\Facades\Toggle;
use Tightenco\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Handle an incoming request.
     *
     * Resolves the active locale here (rather than in a service provider's boot())
     * because this middleware runs after StartSession, so the authenticated user
     * is actually available. User locale always wins; falls back through the
     * organization, control panel setting, then app config. Guests (login, webhooks)
     * have no user or organization, so they skip straight to the control panel setting,
     * except on an organization's public registration pages, which are in its language.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        App::setLocale(
            $user?->locale
            ?: ($user->organization ?? $this->publicOrganization($request))?->default_locale
            ?: Settings::get('default_locale', null)
            ?: config('app.locale')
        );

        // An app plan is a profile in a single-organization install
        if (Tenancy::isSingle()) {
            SingleOrganizationTerms::apply();
        }

        return parent::handle($request, $next);
    }

    /**
     * The organization a public page is for, when the page belongs to one (an organization's
     * registration link): someone who is not signed in has no organization of their own there.
     */
    private function publicOrganization(Request $request): ?Organization
    {
        if (! str_starts_with((string) $request->route()?->getName(), 'public.org.')) {
            return null;
        }

        $organization = $request->route('organization');

        return $organization instanceof Organization
            ? $organization
            : Organization::where('slug', $organization)->first();
    }

    /**
     * Determine the current asset version.
     *
     * @return string|null
     */
    public function version(Request $request)
    {
        return parent::version($request);
    }

    public function menu()
    {
        $path_info = Arr::get($_SERVER, 'REQUEST_URI', null);

        $locale = app()->getLocale();

        if (Tenancy::isSingle()) {
            // One menu for admin and member alike, whatever page this is. What it shows an admin
            // differs from what it shows a member, so they are cached apart.
            $audience = Gate::allows('admin') ? 'admin' : 'member';
            $menu = FastCache::retrieve("unified_menu:{$locale}:{$audience}", function () {
                return Menu::unified();
            });
        } elseif ($path_info && Str::of($path_info)->explode('/')[1] == 'admin' && Gate::allows('admin')) {
            $menu = FastCache::retrieve("admin_menu:{$locale}", function () {
                return Menu::build('admin');
            });
        } else {
            $menu = FastCache::retrieve("org_menu:{$locale}", function () {
                return Menu::build('organization');
            });
        }

        $items = collect($menu)->map(function ($item) {
            if (Arr::has($item, 'submenu')) {
                $item['submenu'] = collect(Arr::get($item, 'submenu', []))->filter(function ($item) {
                    return $item['perm'];
                })->sortBy(function ($item, $key) {
                    return $item['order'];
                })->values();
            }

            return $item;
        })->filter(function ($item) {
            return $item['perm'];
        })->sortBy(function ($item, $key) {
            return $item['order'];
        })->values();

        return $items;
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array
     */
    public function share(Request $request)
    {
        $headers = $request->header();
        // if (array_key_exists('content-type', $headers) && in_array($headers['content-type'])) {
        if (! in_array(true, Arr::get($headers, 'x-inertia', [])) && in_array('application/json', Arr::get($headers, 'content-type', []))) {
            return [];
        }

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $request->user()?->only(['first_name', 'last_name', 'username', 'id', 'name']),
                'can' => $request->user() ? [
                    'admin' => $request->user()->can('admin'),
                ]
                : [
                    'admin' => false,
                ],
                'organization' => [
                    'name' => $request->user()?->organization->name,
                ],
                'status' => $request->user()?->organization?->status,
            ],
            'step' => $request->user()?->organization->setting('step') ?? 0,
            // The organizations the user can narrow their lists to, and the one they have chosen for every page
            'org_filter' => fn () => $request->user() ? app(OrganizationFilter::class)->shared($request->user(), $request) : null,
            // Whether to remind the user to add a recovery email (they have an organization address and no usable one)
            'recovery_reminder' => fn () => $request->user() ? app(RecoveryEmailService::class)->needsReminder($request->user()->username) : false,
            // Set on every page of a shared app, whichever controller draws it, for the shared app layout
            'shared_app' => fn () => $request->user() ? SharedAppContext::fromRequest($request) : null,
            /*'ziggy' => function () use ($request) {
                return array_merge((new Ziggy)->toArray(), [
                    'location' => $request->url(),
                ]);
            },*/
            'menu' => $request->user() ? $this->menu() : null,
            // Always included so partial reloads (e.g. polling) pick up the now-empty flash
            // instead of keeping the previous notice and re-showing its toast every time.
            'notices' => Inertia::always(fn () => [
                'success' => session('success'),
                'error' => session('error'),
                'warning' => session('warning'),
            ]),
            // How many app instances are out of date, for the admin menu
            'pending_updates_count' => fn () => $request->user() && Gate::allows('admin') ? app(PendingUpdates::class)->count() : 0,
            // Whether the queued billing update of the organization is still running or failed
            'billing_sync' => fn () => $request->user()?->organization ? BillingSyncState::for($request->user()->organization) : null,
            'reset' => [
                'menu' => session('reset_menu') !== null,
                'step' => session('reset_step') !== null,
            ],
            'documentation' => $request->user() ? Settings::get('docs_url') : null,
            'theme' => [
                'primary_color' => Settings::get('primary_color', '#6042B3'),
                'secondary_color' => Settings::get('secondary_color', '#d91698'),
                'text_secondary_color' => Settings::get('text_secondary_color', '#64748b'),
            ],
            'tenancy' => [
                'single' => Tenancy::isSingle(),
            ],
            'language' => app()->getLocale(),
            'locales' => config('locales.available'),
            'flags' => collect(Toggle::all())
                // Features that only make sense with several organizations are off in a single-organization install
                ->map(fn (bool $value, string $key) => $value && ! (Tenancy::isSingle() && in_array($key, FeatureFlags::MULTI_TENANT_ONLY, true)))
                ->mapWithKeys(fn (bool $value, string $key) => [Str::camel($key) => $value])
                ->all(),
        ]);
    }
}
