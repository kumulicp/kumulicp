<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Servers\ServerActivate;
use App\Application;
use App\AppPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateServerRequest;
use App\Server;
use App\Support\Facades\Action;
use App\Support\Facades\ServerInterface;
use App\Support\PlanWebServer;
use App\Support\Volumes\ServerVolumes;
use Illuminate\Http\Request;

class Servers extends Controller
{
    public function index()
    {
        $servers = Server::all();

        return inertia()->render('Admin/Servers/ServersList', [
            'servers' => $servers->map(function ($server) {
                return [
                    'id' => $server->id,
                    'name' => $server->name,
                    'host' => $server->host,
                    'type' => $server->type,
                    'status' => $server->status,
                ];
            }),
            'applications' => Application::all()->map(function ($app) {
                return [
                    'text' => $app->name,
                    'value' => $app->slug,
                ];
            }),
            'interfaces' => [
                'web' => ServerInterface::all('web'),
                'database' => ServerInterface::all('database'),
                'email' => ServerInterface::all('email'),
                'sso' => ServerInterface::all('sso'),
            ],
            'breadcrumbs' => [
                [
                    'label' => 'Servers',
                ],
            ],
        ]);
    }

    public function show(Server $server)
    {
        return inertia()->render('Admin/Servers/ServerView', [
            'volumes' => ServerVolumes::applies($server) ? ServerVolumes::summary($server) : null,
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'host' => $server->host,
                'address' => $server->address,
                'has_api_key' => (bool) $server->api_key,
                'ip' => $server->ip,
                'internal_address' => $server->internal_address,
                'ca_cert' => $server->ca_cert,
                'type' => $server->type,
                'interface' => $server->interface,
                'default_web_server' => $server->default_web_server,
                'default_email_server' => $server->default_email_server,
                'default_database_server' => $server->default_database_server,
                'settings' => $server->settings,
                'status' => $server->status,
                'default' => ($server->default_web_server || $server->default_email_server || $server->default_database_server),
                'app_instance' => $server->app_instance ? [
                    'id' => $server->app_instance->id,
                    'label' => $server->app_instance->label,
                    'organization_id' => $server->app_instance->organization_id,
                ] : [],
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/server/servers',
                    'label' => __('admin.servers.servers'),
                ],
                [
                    'label' => $server->name,
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'type' => 'required|string',
            'interface' => 'required|string',
            'location' => 'required|in:external,internal',
            'app' => 'nullable|required_if:location,internal|exists:applications,slug',
            'plan' => 'nullable|required_if:location,internal|exists:app_plans,id',
        ]);

        $server = new Server;
        $server->name = $validated['name'];
        $server->type = $validated['type'];
        $server->interface = $validated['interface'];
        $server->status = 'active';

        $profile = ServerInterface::profile($server);
        if (method_exists($profile, 'defaultSettings')) {
            $server->settings = $profile->defaultSettings();
        }

        $server->save();

        // The first web server is where the plans that had none run
        if ($server->type === 'web') {
            PlanWebServer::fillAllBlank();
        }

        $app = Application::where('slug', $validated['app'])->first();
        $plan = AppPlan::find($validated['plan']);

        if ($validated['location'] === 'internal') {
            Action::execute(new ServerActivate($server, $app, $plan, $validated['name']));
        }

        return redirect("/admin/server/servers/{$server->id}/edit")->with('success', __('admin.servers.added', ['server' => $server->name]));
    }

    public function edit(Server $server)
    {
        $successful_test_count = $server->type == 'email' ? $server->successfulBaseTests()->count() : $server->successfulAppTests()->count();
        $profile = ServerInterface::profile($server);
        $server_description = $profile->description();
        $has_config_test = method_exists($profile, 'configTest') && $profile->configTest();

        return inertia()->render('Admin/Servers/ServerEdit', [
            'has_volumes' => ServerVolumes::applies($server),
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'host' => $server->host,
                'address' => $server->address,
                'has_api_key' => (bool) $server->api_key,
                'has_api_secret' => (bool) $server->api_secret,
                'ip' => $server->ip,
                'internal_address' => $server->internal_address,
                'ca_cert' => $server->ca_cert,
                'type' => $server->type,
                'interface' => $server->interface,
                'default' => ($server->default_web_server || $server->default_email_server || $server->default_database_server),
                'settings' => $server->settings ? $server->settings : [],
                'status' => $server->status,
                'description' => $server_description,
                'app_instance' => $server->app_instance ? [
                    'id' => $server->app_instance->id,
                    'label' => $server->app_instance->label,
                    'organization_id' => $server->app_instance->organization_id,
                ] : [],
                'default_backup_server' => $server->default_backup_server_id,
                'is_backup_server' => $server->is_backup_server,
                'app_servers' => $server->app_servers->pluck('id')->values(),
            ],
            // The app servers a database or SSO server can be said to be reachable from
            'app_server_options' => in_array($server->type, ['database', 'sso'], true)
                ? Server::where('type', 'web')->orderBy('name')->get(['id', 'name'])->map(fn (Server $web) => ['id' => $web->id, 'name' => $web->name])->values()
                : [],
            'backup_servers' => Server::where('is_backup_server', true)->where('type', $server->type)->whereNot('id', $server->id)->get()->map(function ($server) {
                /** @var array{id: int|null, name: string} */
                return [
                    'id' => $server->id,
                    'name' => $server->name,
                ];
            })->push(['id' => $server->id, 'name' => 'Self'])
                ->push(['id' => null, 'name' => 'None']),
            'can' => [
                'activate' => $successful_test_count > 0,
                'test_settings' => (bool) $has_config_test,
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/server/servers',
                    'label' => __('admin.servers.servers'),
                ],
                [
                    'url' => '/admin/server/servers/'.$server->id,
                    'label' => $server->name,
                ],
            ],
        ]);
    }

    public function update(UpdateServerRequest $request, Server $server)
    {
        $validated = $request->validated();

        $server->name = $validated['name'];
        $server->host = $validated['host'];
        $server->address = $validated['address'];
        $server->ip = $validated['ip'];
        $server->internal_address = $validated['internal_address'];
        $server->ca_cert = $validated['ca_cert'] ?? null;
        $server->settings = $validated['settings'] ?? null;
        $server->default_backup_server_id = $validated['default_backup_server'] ?? null;
        $server->is_backup_server = $validated['is_backup_server'] ?? false;

        // Blank means "leave unchanged" — secrets are never sent back to the
        // frontend, so only overwrite when a new value was submitted.
        if (! empty($validated['api_key'])) {
            $server->api_key = $validated['api_key'];
        }
        if (! empty($validated['api_secret'])) {
            $server->api_secret = $validated['api_secret'];
        }

        $server->save();

        if (in_array($server->type, ['database', 'sso'], true)) {
            $server->app_servers()->sync($validated['app_servers'] ?? []);
        }

        return redirect('/admin/server/servers/'.$server->id)->with('success', __('admin.servers.updated', ['server' => $server->name]));
    }

    public function confirm(Server $server)
    {
        if ($server->tests()->count() > 0) {
            $server->status = 'active';
            $server->save();

            return redirect("/admin/server/servers/{$server->id}")->with('success', __('admin.servers.validated', ['server' => $server->name]));
        }

        return redirect("/admin/server/servers/{$server->id}")->with('error', 'No successfully run tests found. You must successfully run a test before you can enable this server.');
    }

    public function testSettings(Server $server)
    {
        $profile = ServerInterface::profile($server);
        $test_class = method_exists($profile, 'configTest') ? $profile->configTest() : null;

        if (! $test_class) {
            return back()->with('error', __('admin.servers.noConfigTest'));
        }

        $result = (new $test_class($server))->run();

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function set_default($server)
    {
        $server = Server::find($server);

        $default_server_type = "default_{$server->type}_server";

        if ($server) {
            $current_default_server = Server::where($default_server_type, 1)->update([$default_server_type => 0]);
            $server->$default_server_type = 1;
            $server->save();
        }

        return redirect("/admin/server/servers/{$server->id}")->with('success', __('admin.servers.is_default', ['server' => $server->name]));
    }

    public function chart(Server $server)
    {
        return inertia()->render('Admin/Servers/ServerChart', [
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'chart' => $server->setting('chart'),
            ],
            'breadcrumbs' => [
                [
                    'url' => '/admin/server/servers',
                    'label' => __('admin.servers.servers'),
                ],
                [
                    'url' => '/admin/server/servers/'.$server->id,
                    'label' => $server->name,
                ],
                [
                    'label' => __('admin.servers.chart'),
                ],
            ],
        ]);
    }

    public function destroy(Server $server)
    {
        if ($server->status == 'inactive') {
            $server->delete();
        }

        return redirect('/admin/server/servers')->with('success', __('admin.servers.deleted'));
    }
}
