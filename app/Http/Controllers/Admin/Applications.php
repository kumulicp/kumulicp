<?php

namespace App\Http\Controllers\Admin;

use App\Application;
use App\AppPlan;
use App\AppScreenshot;
use App\AppVersion;
use App\ChartSource;
use App\Enums\ApplicationSource;
use App\Http\Controllers\Controller;
use App\Integrations\Applications\AppProfile;
use App\Services\Application\ApplicationReadiness;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Tenancy;
use App\Support\PlanWebServer;
use App\Support\Purifier\RichText;
use App\Support\SingleModePlan;
use App\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OffloadProject\Toggle\Facades\Toggle;

class Applications extends Controller
{
    public function index(Request $request)
    {
        $catalog = AppProfile::compatibilityCatalog();

        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(['enabled', 'disabled', 'all'])],
            'source' => ['nullable', Rule::enum(ApplicationSource::class)],
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:100',
            'capability' => ['nullable', Rule::in(array_keys($catalog))],
        ]);
        $status = $filters['status'] ?? 'enabled';

        // Capabilities live on the PHP app profiles rather than in the database,
        // so resolve the matching slugs up front and filter the query by them.
        $capability_slugs = ($filters['capability'] ?? null)
            ? Application::available()->pluck('slug')
                ->filter(fn (string $slug) => ApplicationFacade::profile($slug)->isCompatible($filters['capability']))
                ->values()
                ->all()
            : null;

        $apps = Application::available()
            ->with(['tags', 'versions' => fn ($query) => $query->where('status', 'active')])
            ->search($filters['search'] ?? null)
            ->withAnyTag($filters['tags'] ?? [])
            ->when($status !== 'all', fn ($query) => $query->where('enabled', $status === 'enabled'))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('source', $source))
            ->when($capability_slugs !== null, fn ($query) => $query->whereIn('slug', $capability_slugs))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return inertia()->render('Admin/Applications/AppsList', [
            'apps' => $apps->map(function ($app) {
                return [
                    'id' => $app->id,
                    'slug' => $app->slug,
                    'name' => $app->name,
                    'status' => $app->enabled ? __('labels.ready') : __('labels.not_ready'),
                    'source' => $app->source->label(),
                    'tags' => $app->tags->sortBy('name')->pluck('name')->values()->all(),
                    'versions' => $app->versions->map(fn (AppVersion $version) => [
                        'id' => $version->id,
                        'version' => $version->name,
                        'chart_version' => $version->setting('chart_version'),
                        'updates' => $version->updateSummary(),
                    ])->all(),
                ];
            }),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $status,
                'source' => $filters['source'] ?? '',
                'tags' => $filters['tags'] ?? [],
                'capability' => $filters['capability'] ?? '',
            ],
            // Built from the enum so a new source shows up here without UI changes
            'filter_options' => [
                'capabilities' => collect($catalog)
                    ->map(fn ($flag, $key) => ['value' => $key, 'text' => $flag['label']])
                    ->values()
                    ->all(),
                'sources' => collect(ApplicationSource::cases())
                    ->reject(fn (ApplicationSource $source) => $source === ApplicationSource::HelmForge && Toggle::inactive('helmforge'))
                    ->map(fn (ApplicationSource $source) => ['value' => $source->value, 'text' => $source->label()])
                    ->all(),
                'tags' => Tag::has('applications')->orderBy('name')->get(['name', 'slug'])
                    ->map(fn (Tag $tag) => ['value' => $tag->slug, 'text' => $tag->name])
                    ->all(),
            ],
            'meta' => [
                'total' => $apps->total(),
                'pages' => $apps->lastPage(),
                'page' => $apps->currentPage(),
            ],
            'breadcrumbs' => [
                [
                    'label' => __('admin.applications.apps'),
                ],
            ],
        ]);
    }

    /**
     * Looks again for the apps that should be in the list, in case one slipped through: the apps of the
     * registered profiles (the built-in ones and those from plugins) that have no row yet, and the charts
     * of the HelmForge chart sources. The catalog is fetched over the network and can be big, so it is
     * left to a queue worker, as the daily sync is.
     */
    public function rescan()
    {
        $before = Application::pluck('slug');

        ApplicationFacade::all();

        $added = Application::pluck('slug')->diff($before)->count();

        // What an app is ready for follows the plans, versions and servers it has now
        ApplicationReadiness::syncAll();

        if (Toggle::active('helmforge') && ChartSource::where('enabled', true)->exists()) {
            Artisan::queue('catalog:sync');

            return redirect('/admin/apps')->with('success', __('admin.applications.rescanned_catalog', ['count' => $added]));
        }

        return redirect('/admin/apps')->with('success', __('admin.applications.rescanned', ['count' => $added]));
    }

    public function store(Request $request)
    {

        /* Validate */
        $validatedData = $request->validate([
            'name' => 'required|string',
            'slug' => 'required|alpha_dash|string|lowercase|unique:applications,slug',
            'category' => 'required|string',
            'description' => 'required|string',
        ]);

        $name = $request->name;
        $slug = Str::snake($request->slug);

        $app = new Application;
        $app->name = $name;
        $app->slug = $slug;
        $app->source = ApplicationSource::Generic;
        $app->category = $request->category;
        $app->short_description = strip_tags($request->description);
        $app->description = RichText::clean($request->description);
        $app->enabled = false;
        $app->save();

        $version = new AppVersion;
        $version->name = '1.0';
        $version->application_id = $app->id;
        $version->roles = [];
        $version->settings = [];
        $version->status = 'deactivated';
        $version->save();

        $plan = new AppPlan;
        $plan->name = __('admin.applications.plans.first_plan_name');
        $plan->application_id = $app->id;
        $plan->description = __('admin.applications.plans.first_plan_description');
        $plan->features = [];
        $plan->display_order = 1;
        $plan->settings = [
            'base' => [],
            'standard' => [],
            'basic' => [],
            'storage' => [],
            'application' => [],
        ];
        SingleModePlan::enforce($plan);
        PlanWebServer::forNewPlan($plan);
        $plan->save();

        return redirect("/admin/apps/{$slug}")->with('success', __('admin.applications.added', ['app' => $app->name]));
    }

    public function show(Application $app)
    {
        $profile_compatibility = ApplicationFacade::profile($app)->compatibility();

        $compatibility = collect(AppProfile::compatibilityCatalog())
            ->map(function ($flag, $key) use ($profile_compatibility) {
                return [
                    'key' => $key,
                    'label' => $flag['label'],
                    'description' => $flag['description'],
                    'available' => in_array($key, $profile_compatibility),
                ];
            })
            ->values();

        $readiness = new ApplicationReadiness($app);

        return inertia()->render('Admin/Applications/AppView', [
            'discover_url' => Tenancy::isSingle() ? "/discover/{$app->slug}" : null,
            'readiness' => [
                'status' => $readiness->status(),
                'items' => $readiness->issues(),
            ],
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
                'category' => $app->category,
                'short_description' => $app->short_description,
                'description' => $app->description,
                'enabled' => $app->enabled == 1 ? true : false,
                'compatibility' => $compatibility,
                'screenshots' => $app->screenshots->map(function ($screenshot) {
                    return [
                        'id' => $screenshot->id,
                        'url' => $screenshot->url,
                    ];
                }),
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/apps',
                    'label' => __('admin.applications.apps'),
                ],
                [
                    'label' => $app->name,
                ],
            ],
        ]);
    }

    public function edit(Application $app)
    {
        $readiness = new ApplicationReadiness($app);

        return inertia()->render('Admin/Applications/AppEdit', [
            'discover_url' => Tenancy::isSingle() ? "/discover/{$app->slug}" : null,
            'readiness' => [
                'status' => $readiness->status(),
                'items' => $readiness->issues(),
            ],
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
                'category' => $app->category,
                'tags' => $app->tags->sortBy('name')->pluck('name')->values()->all(),
                'short_description' => $app->short_description,
                'description' => $app->description,
                'enabled' => $app->enabled == 1 ? true : false,
                'status_label' => $app->enabled ? __('labels.ready') : __('labels.not_ready'),
                'screenshots' => $app->screenshots->map(function ($screenshot) {
                    return [
                        'id' => $screenshot->id,
                        'url' => $screenshot->url,
                    ];
                }),
            ],
            'tag_options' => Tag::orderBy('name')->pluck('name'),
            'breadcrumbs' => [
                [
                    'url' => '/admin/apps',
                    'label' => __('admin.applications.apps'),
                ],
                [
                    'label' => $app->name,
                ],
            ],
        ]);
    }

    public function update(Request $request, Application $app)
    {
        /* Validate */
        $validatedData = $request->validate([
            'name' => 'required',
            'category' => 'required|string|max:100',
            'tags' => 'nullable|array|max:30',
            'tags.*' => 'string|max:50',
            'image' => 'nullable|file|image|mimes:png',
            'short_description' => 'required',
            'description' => 'required',
            'screenshots' => 'nullable|array',
            'screenshots.*' => 'file|image|mimes:png,jpg,jpeg,webp',
            'remove_screenshots' => 'nullable|array',
            'remove_screenshots.*' => 'integer|exists:app_screenshots,id',
        ]);

        if ($request->file('image')) {
            $appImageName = $app->slug.'.png';
            $appImagePath = $request->file('image')->storeAs('images', $appImageName);
        }

        if ($request->remove_screenshots) {
            $screenshotsToRemove = $app->screenshots()->whereIn('id', $request->remove_screenshots)->get();
            foreach ($screenshotsToRemove as $screenshot) {
                Storage::delete('images/screenshots/'.$screenshot->filename);
                $screenshot->delete();
            }
        }

        if ($request->file('screenshots')) {
            $nextOrder = (int) $app->screenshots()->max('display_order') + 1;
            foreach ($request->file('screenshots') as $screenshotFile) {
                $screenshotName = Str::random(40).'.'.$screenshotFile->getClientOriginalExtension();
                $screenshotFile->storeAs('images/screenshots', $screenshotName);

                $screenshot = new AppScreenshot;
                $screenshot->application_id = $app->id;
                $screenshot->filename = $screenshotName;
                $screenshot->display_order = $nextOrder;
                $screenshot->save();
                $nextOrder++;
            }
        }

        $app->name = $request->name;
        $app->category = $request->category;
        $app->short_description = strip_tags($request->short_description);
        $app->description = RichText::clean($request->description);
        $app->save();
        $app->tags()->sync(Tag::findOrCreateMany($request->input('tags', []))->modelKeys());

        return redirect("/admin/apps/{$app->slug}/edit")->with('success', __('admin.applications.updated', ['app' => $app->name]));
    }
}
