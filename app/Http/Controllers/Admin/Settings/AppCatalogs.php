<?php

namespace App\Http\Controllers\Admin\Settings;

use App\ChartSource;
use App\Enums\ApplicationSource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use OffloadProject\Toggle\Facades\Toggle;

/**
 * The chart repositories whose charts are imported as catalog applications. Each can be
 * turned off, so its repository is no longer fetched, or synced now instead of waiting
 * for the daily sync. Only repositories whose values schema has a profile can be synced
 * (ApplicationSource::forChartSource()); the others are listed as unsupported.
 */
class AppCatalogs extends Controller
{
    public function index()
    {
        $sources = ChartSource::withCount('applications')->orderBy('name')->get();

        return inertia('Admin/Settings/AppCatalogs', [
            'sources' => $sources->map(fn (ChartSource $source) => [
                'id' => $source->id,
                'name' => $source->name,
                'url' => $source->url,
                'schema' => ApplicationSource::forChartSource($source)?->label(),
                'enabled' => $source->enabled,
                'app_count' => $source->applications_count,
                'sync_queued_at' => $source->sync_queued_at?->toIso8601String(),
                'last_synced_at' => $source->last_synced_at?->toIso8601String(),
                'last_sync_error' => $source->last_sync_error,
            ])->values(),
            // The HelmForge feature still has to be on for any catalog to sync
            'catalog_feature_enabled' => Toggle::active('helmforge'),
            'breadcrumbs' => [
                [
                    'label' => __('admin.settings.control_panel_settings'),
                    'url' => '/admin/settings',
                ],
                ['label' => __('admin.settings.app_catalogs.app_catalogs')],
            ],
        ]);
    }

    public function update(Request $request, ChartSource $chart_source)
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $chart_source->enabled = $validated['enabled'];

        // A sync still waiting in the queue would stop at a disabled source
        if (! $chart_source->enabled) {
            $chart_source->sync_queued_at = null;
        }

        $chart_source->save();

        $message = $chart_source->enabled ? 'admin.settings.app_catalogs.enabled' : 'admin.settings.app_catalogs.disabled';

        return redirect('/admin/settings/app-catalogs')->with('success', __($message, ['name' => $chart_source->name]));
    }

    public function sync(ChartSource $chart_source)
    {
        $error = match (true) {
            Toggle::inactive('helmforge') => __('admin.settings.app_catalogs.feature_off'),
            ! $chart_source->enabled => __('admin.settings.app_catalogs.sync_disabled', ['name' => $chart_source->name]),
            ApplicationSource::forChartSource($chart_source) === null => __('admin.settings.app_catalogs.sync_unsupported', ['name' => $chart_source->name]),
            default => null,
        };

        if ($error) {
            return redirect('/admin/settings/app-catalogs')->with('error', $error);
        }

        $chart_source->update(['sync_queued_at' => now()]);

        // The repository's index can be big and every new chart version is downloaded, so it runs on a queue worker
        Artisan::queue('catalog:sync', ['source' => $chart_source->slug]);

        return redirect('/admin/settings/app-catalogs')->with('success', __('admin.settings.app_catalogs.sync_queued', ['name' => $chart_source->name]));
    }
}
