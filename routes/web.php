<?php

use App\Http\Controllers\Webhooks\TicketInbound;
use App\Http\Middleware\EnsureRegistrationOpen;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use UniSharp\LaravelFilemanager\Lfm;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::middleware(['auth', 'verified'])->namespace('App\Http\Controllers')->group(function () {

    Route::get('welcome', 'HomeController@welcome')->name('organization.welcome');

    Route::prefix('locations')->group(function () {
        Route::get('countries', 'Account\Locations@countries')->name('locations.countries');
        Route::get('countries/{country}/states', 'Account\Locations@states')->where('country', '[A-Za-z]{2}')->name('locations.states');
    });

    Route::prefix('announcements')->middleware('tenancy:multi')->group(function () {
        Route::get('{id}', 'Account\Announcements@show')->name('organization.announcements.show');
    });

    Route::prefix('admin')->middleware('can:admin')->group(function () {
        Route::get('', 'Admin\Dashboard@index')->name('admin.dashboard');

        Route::prefix('email')->group(function () {
            Route::get('', 'Admin\OrgEmail@index')->name('admin.org.email');
            Route::post('sync', 'Admin\OrgEmail@sync')->name('admin.org.email.sync');
        });

        Route::prefix('apps')->group(function () {
            Route::get('', 'Admin\Applications@index')->name('app.index');
            Route::get('create', 'Admin\Applications@create')->name('app.create');
            Route::post('', 'Admin\Applications@store')->name('app.store');
            Route::post('rescan', 'Admin\Applications@rescan')->name('app.rescan');
            Route::prefix('{app:slug}')->group(function () {
                Route::get('', 'Admin\Applications@show');
                Route::get('edit', 'Admin\Applications@edit');
                Route::post('', 'Admin\Applications@update');
                Route::prefix('plans')->group(function () {
                    Route::get('', 'Admin\Applications\Plans@index')->name('app.plans');
                    Route::get('retrieve', 'Admin\Applications\Plans@retrieve')->name('app.plans.retrieve');
                    Route::post('', 'Admin\Applications\Plans@store')->name('app.plans.store');
                    Route::post('default', 'Admin\Applications\Plans@storeDefault')->name('app.plans.default');
                    Route::post('update_order', 'Admin\Applications\Plans@updateOrder')->name('app.plans.update_order');
                    Route::prefix('bulk-edit')->group(function () {
                        Route::get('', 'Admin\Applications\Plans\BulkEdit@view')->name('app.plans.bulk.view');
                        Route::get('edit', 'Admin\Applications\Plans\BulkEdit@edit')->name('app.plans.bulk.edit');
                        Route::post('edit', 'Admin\Applications\Plans\BulkEdit@update')->name('app.plans.bulk.update');
                        Route::middleware('tenancy:multi')->group(function () {
                            Route::get('features', 'Admin\Applications\Plans\BulkEdit@editFeatures')->name('app.plans.bulk.features');
                            Route::put('features', 'Admin\Applications\Plans\BulkEdit@updateFeatures')->name('app.plans.bulk.features.update');
                        });
                        Route::get('configurations', 'Admin\Applications\Plans\BulkEdit@editConfigurations')->name('app.plans.bulk.configurations');
                        Route::put('configurations', 'Admin\Applications\Plans\BulkEdit@updateConfigurations')->name('app.plans.bulk.configurations.update');
                        Route::get('configurations/chart-settings', 'Admin\Applications\Plans\BulkEdit@chartSettings')->name('app.plans.bulk.configurations.chart_settings');
                    });
                    Route::prefix('{plan}')->group(function () {
                        Route::get('', 'Admin\Applications\Plans@show')->name('app.plans.show');
                        Route::get('edit', 'Admin\Applications\Plans@edit')->name('app.plans.edit');
                        Route::post('', 'Admin\Applications\Plans@update')->name('app.plans.update');
                        Route::post('clone', 'Admin\Applications\Plans@clone')->name('app.plans.clone');
                        Route::get('remove', 'Admin\Applications\Plans@remove')->name('app.plans.remove');
                        Route::get('archive', 'Admin\Applications\Plans@archive')->name('app.plans.archive');
                        Route::get('unarchive', 'Admin\Applications\Plans@unarchive')->name('app.plans.unarchive');
                        Route::middleware('tenancy:multi')->group(function () {
                            Route::get('subscription', 'Admin\Applications\Plans\Subscription@edit')->name('app.plans.subscription.edit');
                            Route::put('subscription', 'Admin\Applications\Plans\Subscription@update')->name('app.plans.subscription.update');
                        });
                        Route::middleware('tenancy:multi')->group(function () {
                            Route::get('features', 'Admin\Applications\Plans\Features@edit')->name('app.plans.features.edit');
                            Route::put('features', 'Admin\Applications\Plans\Features@update')->name('app.plans.features.update');
                            Route::get('features/{name}/instances', 'Admin\Applications\Plans\Features@instances')->name('app.plans.features.instances')->where('name', '[A-Za-z0-9_.-]+');
                        });
                        Route::get('configurations', 'Admin\Applications\Plans\Configurations@edit')->name('app.plans.configurations.edit');
                        Route::put('configurations', 'Admin\Applications\Plans\Configurations@update')->name('app.plans.configurations.update');
                        Route::get('configurations/chart-settings', 'Admin\Applications\Plans\Configurations@chartSettings')->name('app.plans.configurations.chart_settings');
                        Route::get('configurations/{name}/instances', 'Admin\Applications\Plans\Configurations@instances')->name('app.plans.configurations.instances')->where('name', '[A-Za-z][A-Za-z0-9_.-]*');
                        Route::put('volumes/{volume}', 'Admin\Applications\Plans\Configurations@updateVolume')->name('app.plans.volumes.update');
                        Route::post('configurations/preview', 'Admin\Applications\Plans\Configurations@preview')->name('app.plans.configurations.preview');
                        Route::post('configurations/preview/example', 'Admin\Applications\Plans\Configurations@generatePreview')->name('app.plans.configurations.preview.example');
                        Route::get('history', 'Admin\Applications\Plans\History@index')->name('app.plans.history');
                        Route::get('history/{revision}', 'Admin\Applications\Plans\History@show')->name('app.plans.history.show');
                        Route::get('history/{revision}/restore', 'Admin\Applications\Plans\History@restorePreview')->name('app.plans.history.restore.preview');
                        Route::post('history/{revision}/restore', 'Admin\Applications\Plans\History@restore')->name('app.plans.history.restore');
                        Route::get('draft', 'Admin\Applications\Plans\Drafts@show')->name('app.plans.draft');
                        Route::post('draft', 'Admin\Applications\Plans\Drafts@store')->name('app.plans.draft.store');
                        Route::put('draft', 'Admin\Applications\Plans\Drafts@update')->name('app.plans.draft.update');
                        Route::delete('draft', 'Admin\Applications\Plans\Drafts@destroy')->name('app.plans.draft.destroy');
                        Route::post('draft/rebase', 'Admin\Applications\Plans\Drafts@rebase')->name('app.plans.draft.rebase');
                        Route::post('draft/publish', 'Admin\Applications\Plans\Drafts@publish')->name('app.plans.draft.publish');
                        Route::get('secrets', 'Admin\Applications\Plans\Secrets@edit')->name('app.plans.secrets.edit');
                        Route::put('secrets', 'Admin\Applications\Plans\Secrets@update')->name('app.plans.secrets.update');
                        Route::post('secrets/reveal', 'Admin\Applications\Plans\Secrets@reveal')->name('app.plans.secrets.reveal');
                    });
                });
                Route::prefix('charts')->group(function () {
                    Route::get('', 'Admin\Applications\Charts@index')->name('app.charts');
                    Route::post('', 'Admin\Applications\Charts@attach')->name('app.charts.attach');
                    Route::put('{chart}', 'Admin\Applications\Charts@update')->name('app.charts.update');
                });
                Route::prefix('version-groups')->group(function () {
                    Route::post('', 'Admin\Applications\VersionGroups@store')->name('app.version-groups.store');
                    Route::put('{group}', 'Admin\Applications\VersionGroups@update')->name('app.version-groups.update');
                    Route::delete('{group}', 'Admin\Applications\VersionGroups@destroy')->name('app.version-groups.destroy');
                });
                Route::prefix('versions')->group(function () {
                    Route::get('', 'Admin\Applications\Versions@index');
                    Route::post('', 'Admin\Applications\Versions@store')->name('app.store.version');
                    Route::post('check-updates', 'Admin\Applications\Versions@checkUpdates')->name('app.versions.check-updates');
                    Route::prefix('{version:id}')->group(function () {
                        Route::get('', 'Admin\Applications\Versions@edit');
                        Route::post('', 'Admin\Applications\Versions@update');
                        Route::get('enable', 'Admin\Applications\Versions@enable');
                        Route::get('disable', 'Admin\Applications\Versions@disable');
                        Route::post('mass-upgrade', 'Admin\Applications\Versions@massUpgrade');
                        Route::prefix('tests')->group(function () {
                            Route::get('', 'Admin\Applications\Versions\Tests@index')->name('app.versions.tests');
                            Route::post('', 'Admin\Applications\Versions\Tests@store')->name('app.versions.tests.store');
                            Route::post('bypass', 'Admin\Applications\Versions\Tests@bypass')->name('app.versions.tests.bypass');
                            Route::prefix('{run}')->group(function () {
                                Route::get('', 'Admin\Applications\Versions\Tests@show')->name('app.versions.tests.show');
                                Route::post('next', 'Admin\Applications\Versions\Tests@next')->name('app.versions.tests.next');
                                Route::post('cancel', 'Admin\Applications\Versions\Tests@cancel')->name('app.versions.tests.cancel');
                                Route::post('steps/{step}/confirm', 'Admin\Applications\Versions\Tests@confirm')->name('app.versions.tests.confirm');
                                Route::post('steps/{step}/fail', 'Admin\Applications\Versions\Tests@fail')->name('app.versions.tests.fail');
                                Route::post('steps/{step}/retry', 'Admin\Applications\Versions\Tests@retry')->name('app.versions.tests.retry');
                                Route::post('steps/{step}/ignore', 'Admin\Applications\Versions\Tests@ignore')->name('app.versions.tests.ignore');
                                Route::post('steps/{step}/abandon', 'Admin\Applications\Versions\Tests@abandon')->name('app.versions.tests.abandon');
                            });
                        });
                        Route::prefix('images')->group(function () {
                            Route::get('', 'Admin\Applications\Versions\Images@index')->name('app.versions.images');
                            Route::get('discover', 'Admin\Applications\Versions\Images@discover')->name('app.versions.images.discover');
                            Route::post('', 'Admin\Applications\Versions\Images@store')->name('app.versions.images.store');
                            Route::put('{image}', 'Admin\Applications\Versions\Images@update')->name('app.versions.images.update');
                            Route::delete('{image}', 'Admin\Applications\Versions\Images@destroy')->name('app.versions.images.destroy');
                        });
                        Route::get('roles', 'Admin\Applications\Versions@roles')->name('discover.apps.versions.roles');
                        Route::post('roles', 'Admin\Applications\Versions@updateRoles')->name('discover.apps.versions.roles.update');
                    });
                });
                Route::prefix('roles')->group(function () {
                    Route::get('', 'Admin\Applications\Roles@index')->name('admin.roles');
                    Route::get('create', 'Admin\Applications\Roles@create')->name('admin.roles.create');
                    Route::post('', 'Admin\Applications\Roles@store')->name('admin.roles.store');
                    Route::prefix('{group}')->group(function () {
                        Route::get('edit', 'Admin\Applications\Roles@edit')->name('admin.roles.edit');
                        Route::post('', 'Admin\Applications\Roles@update')->name('admin.roles.update');
                        Route::get('remove', 'Admin\Applications\Roles@remove')->name('admin.roles.remove');
                        Route::get('enable', 'Admin\Applications\Roles@enable')->name('admin.roles.enable');
                        Route::get('disable', 'Admin\Applications\Roles@disable')->name('admin.roles.disable');
                    });
                });
            });
        });

        Route::prefix('support')->middleware('toggle:tickets')->group(function () {
            Route::prefix('settings')->group(function () {
                Route::get('', 'Admin\TicketSettings@show')->name('admin.tickets.settings');
                Route::post('policies', 'Admin\TicketSettings@storePolicy')->name('admin.tickets.settings.policies.store');
                Route::put('policies/{policy}', 'Admin\TicketSettings@updatePolicy')->name('admin.tickets.settings.policies.update');
                Route::delete('policies/{policy}', 'Admin\TicketSettings@destroyPolicy')->name('admin.tickets.settings.policies.destroy');
                Route::put('categories/{category}', 'Admin\TicketSettings@updateCategory')->name('admin.tickets.settings.categories.update');
                Route::put('automation', 'Admin\TicketSettings@updateAutomation')->name('admin.tickets.settings.automation');
            });
            Route::prefix('canned')->group(function () {
                Route::get('', 'Admin\TicketCannedResponses@index')->name('admin.tickets.canned.index');
                Route::post('', 'Admin\TicketCannedResponses@store')->name('admin.tickets.canned.store');
                Route::put('{response}', 'Admin\TicketCannedResponses@update')->name('admin.tickets.canned.update');
                Route::delete('{response}', 'Admin\TicketCannedResponses@destroy')->name('admin.tickets.canned.destroy');
            });
            Route::prefix('reports')->group(function () {
                Route::get('', 'Admin\TicketReports@index')->name('admin.tickets.reports');
                Route::get('export.csv', 'Admin\TicketReports@export')->name('admin.tickets.reports.export');
            });
            Route::get('people/{user}/export', 'Admin\TicketReports@exportPerson')->name('admin.tickets.people.export');
            Route::prefix('integrations')->group(function () {
                Route::get('', 'Admin\TicketIntegrations@index')->name('admin.tickets.integrations.index');
                Route::get('create', 'Admin\TicketIntegrations@create')->name('admin.tickets.integrations.create');
                Route::post('', 'Admin\TicketIntegrations@store')->name('admin.tickets.integrations.store');
                Route::prefix('{integration}')->where(['integration' => '[0-9]+'])->group(function () {
                    Route::get('edit', 'Admin\TicketIntegrations@edit')->name('admin.tickets.integrations.edit');
                    Route::put('', 'Admin\TicketIntegrations@update')->name('admin.tickets.integrations.update');
                    Route::delete('', 'Admin\TicketIntegrations@destroy')->name('admin.tickets.integrations.destroy');
                    Route::put('enabled', 'Admin\TicketIntegrations@setEnabled')->name('admin.tickets.integrations.enabled');
                    Route::post('test', 'Admin\TicketIntegrations@test')->middleware('throttle:20,1,tickets-integration-test:')->name('admin.tickets.integrations.test');
                    Route::post('secret/rotate', 'Admin\TicketIntegrations@rotateSecret')->name('admin.tickets.integrations.secret.rotate');
                    Route::post('secret/reveal', 'Admin\TicketIntegrations@revealSecret')->name('admin.tickets.integrations.secret.reveal');
                    Route::get('deliveries', 'Admin\TicketIntegrations@deliveries')->name('admin.tickets.integrations.deliveries');
                    Route::get('deliveries/{delivery}', 'Admin\TicketIntegrations@delivery')->name('admin.tickets.integrations.delivery');
                    Route::post('deliveries/{delivery}/redeliver', 'Admin\TicketIntegrations@redeliver')->name('admin.tickets.integrations.redeliver');
                });
            });
            Route::post('categories', 'Admin\Tickets@storeCategory')->name('admin.tickets.categories.store');
            Route::delete('categories/{category}', 'Admin\Tickets@destroyCategory')->name('admin.tickets.categories.destroy');
            Route::prefix('tickets')->group(function () {
                Route::get('', 'Admin\Tickets@index')->name('admin.tickets.index');
                Route::get('{number}', 'Admin\Tickets@show')->whereNumber('number')->name('admin.tickets.show');
                Route::post('{number}', 'Admin\Tickets@update')->whereNumber('number')->name('admin.tickets.update');
                Route::post('{number}/messages', 'Admin\Tickets@reply')->whereNumber('number')->middleware('throttle:'.config('tickets.throttle.reply').',tickets-reply:')->name('admin.tickets.reply');
                Route::put('{number}/messages/{message}', 'Admin\Tickets@updateMessage')->whereNumber('number')->name('admin.tickets.messages.update');
                Route::post('{number}/merge', 'Admin\Tickets@merge')->whereNumber('number')->name('admin.tickets.merge');
                Route::post('{number}/messages/{message}/redact', 'Admin\Tickets@redact')->whereNumber('number')->name('admin.tickets.messages.redact');
                Route::post('{number}/canned/{response}', 'Admin\TicketCannedResponses@render')->whereNumber('number')->name('admin.tickets.canned.render');
                Route::delete('{number}', 'Admin\Tickets@destroy')->whereNumber('number')->name('admin.tickets.destroy');
                Route::post('{number}/time', 'Admin\Tickets@logTime')->whereNumber('number')->name('admin.tickets.time.store');
                Route::delete('{number}/time/{entry}', 'Admin\Tickets@deleteTime')->whereNumber('number')->name('admin.tickets.time.destroy');
                Route::post('{number}/issues', 'Admin\Tickets@createIssue')->whereNumber('number')->name('admin.tickets.issues.store');
                Route::get('{number}/poll', 'Admin\Tickets@poll')->whereNumber('number')->middleware('throttle:'.config('tickets.throttle.poll').',tickets-poll:')->name('admin.tickets.poll');
                Route::put('{number}/watchers', 'Admin\Tickets@updateWatchers')->whereNumber('number')->name('admin.tickets.watchers');
                Route::put('{number}/subscription', 'Admin\Tickets@updateSubscription')->whereNumber('number')->name('admin.tickets.subscription');
            });
        });

        Route::resource('organizations', 'Admin\Organizations')->middleware('block-test-orgs');
        Route::prefix('organizations')->middleware('block-test-orgs')->group(function () {
            Route::prefix('{organization}')->group(function () {
                // The organization's own hub pages repeat the server-wide Tasks, Logs and Domains
                // pages and the Apps list, so a single-organization install doesn't have them
                Route::middleware('tenancy:multi')->group(function () {
                    Route::get('logs', 'Admin\Organizations@logs')->name('organizations.logs');
                    Route::get('tasks', 'Admin\Organizations@tasks')->name('organizations.tasks');
                    Route::get('domains', 'Admin\Organizations\Domains@index')->name('organizations.domains.index');
                });
                // An organization's subscription and lifecycle only exist for a hosting
                // provider: a single-organization install has exactly one, and it stays
                Route::middleware('tenancy:multi')->group(function () {
                    Route::get('remove', 'Admin\Organizations@remove')->name('organizations.remove');
                    Route::get('reactivate', 'Admin\Organizations@reactivate')->name('organizations.reactivate');
                    Route::get('deactivate', 'Admin\Organizations@deactivate')->name('organizations.deactivate');
                    Route::post('update_subscription', 'Admin\Organizations@update_subscription')->name('organizations.update_subscription');
                    Route::post('change_plan', 'Admin\Organizations@change_plan')->name('organizations.change_plan');
                    Route::post('schedule_deletion', 'Admin\Organizations@schedule_deletion')->name('organizations.schedule_deletion');
                    Route::post('notify_deletion', 'Admin\Organizations@notify_deletion')->name('organizations.notify_deletion');
                    Route::delete('schedule_deletion', 'Admin\Organizations@cancel_deletion')->name('organizations.cancel_deletion');
                });
                Route::resource('backups', 'Admin\Organizations\BackupRestore')->middleware('toggle:app-backups');
                Route::get('backups/{backup}/restore', 'Admin\Organizations\BackupRestore@restore')->name('organizations.backup.restore')->middleware('toggle:app-backups');
                Route::post('backups/{backup}/restore', 'Admin\Organizations\BackupRestore@restore')->middleware('toggle:app-backups');
                Route::prefix('apps')->group(function () {
                    Route::get('', 'Admin\Organizations\Applications@index')->name('organizations.applications.index')->middleware('tenancy:multi');
                    Route::prefix('{app}')->group(function () {
                        Route::get('', 'Admin\Organizations\Applications@show')->name('organizations.app.show');
                        Route::get('edit', 'Admin\Organizations\Applications@edit')->name('organizations.app.edit');
                        Route::get('helm-values', 'Admin\Organizations\Applications@helmValues')->name('organizations.app.helm_values');
                        Route::get('move', 'Admin\Organizations\Applications@move')->name('organizations.app.move');
                        Route::middleware('toggle:app-backups')->group(function () {
                            Route::get('backups', 'Admin\Organizations\AppBackups@index')->name('organizations.app.backups');
                            Route::post('backups', 'Admin\Organizations\AppBackups@store')->name('organizations.app.backups.run');
                            Route::post('backups/{backup}/restore', 'Admin\Organizations\AppBackups@restore')->name('organizations.app.backups.restore');
                        });
                        Route::put('', 'Admin\Organizations\Applications@update')->name('organizations.app.update');
                        Route::put('volumes/{volume}', 'Admin\Organizations\Applications@updateVolume')->name('organizations.app.update_volume');
                        Route::put('volumes/{volume}/claim', 'Admin\Organizations\Applications@updateVolumeClaim')->name('organizations.app.update_volume_claim');
                        Route::put('volumes/{volume}/sizing', 'Admin\Organizations\Applications@updateVolumeSizing')->name('organizations.app.update_volume_sizing');
                        Route::put('domain', 'Admin\Organizations\Applications@updateDomain')->name('organizations.app.update_domain');
                        Route::put('maintenance', 'Admin\Organizations\Applications@maintenance')->name('organizations.app.maintenance');
                        Route::put('settings', 'Admin\Organizations\Applications@updateSettings')->name('organizations.app.update_instance_settings');
                        Route::put('features/{feature}', 'Admin\Organizations\Applications@updateFeature')->name('organizations.app.update_feature');
                        Route::get('run/{action}', 'Admin\Organizations\Applications@run')->name('organizations.app.run');
                        Route::post('update', 'Admin\Organizations\Applications@update_settings')->name('organizations.app.update_settings');
                        Route::post('migrate-database', 'Admin\Organizations\Applications@migrate_database')->name('organizations.app.migrate_database');
                        Route::post('move-sso', 'Admin\Organizations\Applications@move_sso')->name('organizations.app.move_sso');
                        Route::post('move-web', 'Admin\Organizations\Applications@move_web')->name('organizations.app.move_web');
                        Route::post('remove-old-release', 'Admin\Organizations\Applications@remove_old_release')->name('organizations.app.remove_old_release');
                        Route::post('remove-old-sso', 'Admin\Organizations\Applications@remove_old_sso')->name('organizations.app.remove_old_sso');
                        Route::post('confirm-step', 'Admin\Organizations\Applications@confirm_step')->name('organizations.app.confirm_step');
                        Route::delete('', 'Admin\Organizations\Applications@delete')->name('organizations.app.delete');
                        Route::get('activate/{version}', 'Admin\Organizations\Applications@activate')->name('organizations.app.activate');
                        Route::get('upgrade/{version}', 'Admin\Organizations\Applications@upgrade')->name('organizations.app.upgrade');
                    });
                });
                Route::get('servers', 'Admin\Organizations\OrgServers@index')->name('organizations.servers.index');
                Route::put('servers/{orgServer}', 'Admin\Organizations\OrgServers@update')->name('organizations.servers.update');
            });
        });

        Route::prefix('server')->group(function () {
            Route::prefix('updates')->group(function () {
                Route::get('', 'Admin\Updates@index')->name('admin.updates');
                Route::post('dismiss', 'Admin\Updates@dismiss')->name('admin.updates.dismiss');
                Route::post('preview', 'Admin\Updates@preview')->name('admin.updates.preview');
                Route::post('subscriptions/apply', 'Admin\Updates@applySubscriptions')->name('admin.updates.subscriptions.apply');
                Route::post('subscriptions/dismiss', 'Admin\Updates@dismissSubscriptions')->name('admin.updates.subscriptions.dismiss');
                Route::post('apply', 'Admin\Updates@apply')->name('admin.updates.apply');
                Route::post('policy', 'Admin\Updates@policy')->name('admin.updates.policy');
                Route::post('scan', 'Admin\Updates@scan')->name('admin.updates.scan');
            });
            Route::prefix('tasks')->group(function () {
                Route::get('', 'Admin\Tasks@index')->name('tasks');
                Route::post('api', 'Admin\Tasks@api')->name('tasks.api');
                Route::post('bulk/retry', 'Admin\Tasks@bulk_retry')->name('tasks.bulk.retry');
                Route::post('bulk/cancel', 'Admin\Tasks@bulk_cancel')->name('tasks.bulk.cancel');
                Route::post('bulk/delete', 'Admin\Tasks@bulk_delete')->name('tasks.bulk.delete');
                Route::post('dummy', 'Admin\Tasks@dummy')->name('tasks.dummy');
                Route::post('run_schedule', 'Admin\Tasks@run_schedule')->name('tasks.run_schedule');
                Route::post('restart_queue', 'Admin\Tasks@restart_queue')->name('tasks.restart_queue');
                Route::get('retrieve/notifications', 'API\Account\Tasks@index')->name('tasks.index');
                Route::get('{task}', 'Admin\Tasks@show')->whereNumber('task')->name('tasks.show');
                Route::post('{task}/retry', 'Admin\Tasks@retry')->whereNumber('task')->name('tasks.retry');
                Route::post('{task}/cancel', 'Admin\Tasks@cancel')->whereNumber('task')->name('tasks.cancel');
                Route::post('{task}/delete_completed', 'API\Account\Tasks@delete')->name('tasks.delete_completed');
                Route::delete('{task}', 'Admin\Tasks@destroy')->whereNumber('task')->name('tasks.destroy');
            });
            Route::prefix('logs')->group(function () {
                Route::get('', 'Admin\Logs@index')->name('admin.logs.index');
            });
            Route::prefix('security/scans')->group(function () {
                Route::get('', 'Admin\SecurityScans@index')->name('security.scans.index');
                Route::post('', 'Admin\SecurityScans@store')->name('security.scans.store');
                Route::get('apps', 'Admin\SecurityScans@apps')->name('security.scans.apps');
                Route::get('apps/{app_instance}/domains', 'Admin\SecurityScans@appDomains')->name('security.scans.app_domains');
                Route::get('custom-domains', 'Admin\SecurityScans@customDomains')->name('security.scans.custom_domains.index');
                Route::post('custom-domains', 'Admin\SecurityScans@storeCustomDomain')->name('security.scans.custom_domains.store');
                Route::get('custom-namespaces', 'Admin\SecurityScans@customNamespaces')->name('security.scans.custom_namespaces.index');
                Route::post('custom-namespaces', 'Admin\SecurityScans@storeCustomNamespace')->name('security.scans.custom_namespaces.store');
                Route::get('{scan}', 'Admin\SecurityScans@show')->name('security.scans.show');
                Route::delete('{scan}', 'Admin\SecurityScans@destroy')->name('security.scans.destroy');
                Route::patch('{scan}/findings/{finding}', 'Admin\SecurityScans@updateFinding')->name('security.scans.findings.update');
            });
            Route::resource('backup_scheduler/recurring', 'Admin\RecurringBackups')->middleware('toggle:app-backups');
            Route::prefix('backup_scheduler/recurring')->middleware('toggle:app-backups')->group(function () {
                Route::get('{recurrence}/activate', 'Admin\RecurringBackups@activate')->name('server.backup.recurring.activate');
                Route::get('{recurrence}/deactivate', 'Admin\RecurringBackups@deactivate')->name('server.backup.recurring.deactivate');
            });
            Route::resource('servers', 'Admin\Servers');
            Route::prefix('servers')->group(function () {
                Route::get('{server}/confirm', 'Admin\Servers@confirm')->name('server.servers.confirm');
                Route::get('{server}/set_default', 'Admin\Servers@set_default')->name('server.servers.set_default');
                Route::get('{server}/chart', 'Admin\Servers@chart')->name('server.servers.chart');
                Route::post('{server}/test-settings', 'Admin\Servers@testSettings')->name('server.servers.test_settings');
            });
            Route::resource('backup_scheduler', 'Admin\BackupScheduler')->middleware('toggle:app-backups');
        });

        Route::prefix('settings')->group(function () {
            Route::get('', 'Admin\Settings@index')->name('server.settings');
            Route::put('', 'Admin\Settings@update')->name('server.settings.update');
            Route::prefix('invoice')->middleware('tenancy:multi')->group(function () {
                Route::get('', 'Admin\Settings\InvoiceSettings@index')->name('settings.invoice');
                Route::put('', 'Admin\Settings\InvoiceSettings@update')->name('settings.invoice.update');
            });
            Route::get('ldap', 'Admin\Settings\LdapSettings@index')->name('server.settings.ldap');
            Route::put('ldap', 'Admin\Settings\LdapSettings@update')->name('server.settings.ldap.update');
            Route::middleware('tenancy:multi')->group(function () {
                Route::get('registration', 'Admin\Settings\RegistrationSettings@index')->name('settings.registration');
                Route::put('registration', 'Admin\Settings\RegistrationSettings@update')->name('settings.registration.update');
            });
            Route::get('features', 'Admin\Settings\FeatureSettings@index')->name('settings.features');
            Route::put('features', 'Admin\Settings\FeatureSettings@update')->name('settings.features.update');
            Route::get('security-tools', 'Admin\Settings\SecurityToolSettings@index')->name('settings.security_tools');
            Route::put('security-tools', 'Admin\Settings\SecurityToolSettings@update')->name('settings.security_tools.update');
            Route::prefix('sso-providers')->group(function () {
                Route::get('/', 'App\Http\Controllers\Admin\Settings\SsoProviders@index');
                Route::post('/', 'App\Http\Controllers\Admin\Settings\SsoProviders@store');
                Route::get('{provider}', 'App\Http\Controllers\Admin\Settings\SsoProviders@show');
                Route::put('{provider}', 'App\Http\Controllers\Admin\Settings\SsoProviders@update');
                Route::delete('{provider}', 'App\Http\Controllers\Admin\Settings\SsoProviders@destroy');
            });
            Route::prefix('repo-secrets')->group(function () {
                Route::get('/', 'App\Http\Controllers\Admin\Settings\RepoSecrets@index');
                Route::post('/', 'App\Http\Controllers\Admin\Settings\RepoSecrets@store');
                Route::post('mass-migrate', 'App\Http\Controllers\Admin\Settings\RepoSecrets@massMigrate');
                Route::delete('{repoSecret}', 'App\Http\Controllers\Admin\Settings\RepoSecrets@destroy');
            });
            Route::prefix('system-checks')->group(function () {
                Route::get('', 'Admin\Settings\SystemChecks@index')->name('settings.system_checks');
                Route::post('ldap-models', 'Admin\Settings\SystemChecks@ldapModels')->name('settings.system_checks.ldap_models');
                Route::post('ldap-models/correct', 'Admin\Settings\SystemChecks@correctLdapModels')->name('settings.system_checks.ldap_models.correct');
            });
        });

        Route::prefix('service')->group(function () {
            Route::prefix('plans')->middleware('tenancy:multi')->group(function () {
                Route::get('', 'Admin\Plans@index')->name('service.plans');
                Route::get('create', 'Admin\Plans@create')->name('service.plans.create');
                Route::post('', 'Admin\Plans@store')->name('service.plans.store');
                Route::post('update_order', 'Admin\Plans@updateOrder')->name('service.plans.update_order');
                Route::get('{plan}', 'Admin\Plans@edit')->name('service.plans.edit');
                Route::post('{plan}', 'Admin\Plans@update')->name('service.plans.update');
                Route::post('{plan}/clone', 'Admin\Plans@clone')->name('service.plans.clone');
                Route::get('{plan}/remove', 'Admin\Plans@remove')->name('service.plans.remove');
                Route::get('{plan}/archive', 'Admin\Plans@archive')->name('service.plans.archive');
                Route::get('{plan}/unarchive', 'Admin\Plans@unarchive')->name('service.plans.unarchive');
            });
            Route::middleware('tenancy:multi')->group(function () {
                Route::resource('announcements', 'Admin\Announcements');
                Route::prefix('announcements')->group(function () {
                    Route::post('{announcement}/archive', 'Admin\Announcements@archive')->name('server.announcements.archive');
                    Route::get('{announcement}/notify', 'Admin\Announcements@notify')->name('server.announcements.notify');
                });
            });
            Route::prefix('shared-apps')->middleware(['toggle:shared-apps', 'tenancy:multi'])->group(function () {
                Route::get('activate', 'Admin\SharedApps@activate')->name('service.shared-apps.activate');
            });
            Route::middleware(['toggle:shared-apps', 'tenancy:multi'])->prefix('shared-apps/{shared_app}')->group(function () {
                Route::put('version', 'Admin\SharedApps@setVersion')->name('service.shared-apps.version');
                Route::post('tests', 'Admin\SharedApps@startTests')->name('service.shared-apps.tests');
                Route::post('tests/bypass', 'Admin\SharedApps@bypassTests')->name('service.shared-apps.tests.bypass');
                Route::post('activate', 'Admin\SharedApps@deploy')->name('service.shared-apps.deploy');
            });
            Route::resource('shared-apps', 'Admin\SharedApps')->only(['index', 'store', 'show'])->middleware(['toggle:shared-apps', 'tenancy:multi']);
            Route::prefix('domains')->middleware('toggle:domain-registrar')->group(function () {
                Route::get('', 'Admin\Domains@index')->name('service.domains.index');
                Route::get('tlds/refresh', 'Admin\Tlds@refresh')->name('service.domains.tlds.refresh');
                Route::resource('tlds', 'Admin\Tlds');
                Route::get('{domain}', 'Admin\Domains@update')->name('service.domains.update');
            });
        });
        Route::get('server/tests', 'Admin\TestsOverview@index')->name('server.tests');

        Route::prefix('packages')->group(function () {
            Route::get('', 'Admin\Packages@index')->name('admin.packages.index');
            Route::post('download', 'Admin\Packages@download')->name('admin.packages.download');
            Route::post('upload', 'Admin\Packages@uploadModule')->name('admin.packages.upload');
            Route::post('settings', 'Admin\Packages@updateSettings')->name('admin.packages.settings');
            Route::prefix('{vendor}/{package}')->group(function () {
                Route::get('', 'Admin\Packages@show')->name('admin.packages.show');
                Route::delete('', 'Admin\Packages@destroy')->name('admin.packages.destroy');
                Route::post('install', 'Admin\Packages@install')->name('admin.packages.install');
                Route::post('enable', 'Admin\Packages@enable')->name('admin.packages.enable');
                Route::post('disable', 'Admin\Packages@disable')->name('admin.packages.disable');
                Route::post('upgrade', 'Admin\Packages@upgrade')->name('admin.packages.upgrade');
            });
        });
    });

    Route::resources([
        'apps' => 'Account\Applications',
        'groups' => 'Account\Groups',
        'users' => 'Account\Users',
    ]);

    Route::prefix('apps/{app}')->group(function () {
        Route::post('reactivate', 'Account\Applications@reactivate')->name('organization.apps.reactivate');
        Route::get('plans', 'Account\Application\Plans@index')->name('organization.apps.plans');
        Route::get('plans/{plan}', 'Account\Application\Plans@show')->name('organization.apps.plans.view');
        Route::put('plans/{plan}/select', 'Account\Application\Plans@update')->name('organization.apps.plans.select');
        Route::get('plans/{plan}/api', 'Account\Application\Plans@review_api')->name('organization.apps.plans.api');
    });

    Route::prefix('subscription')->middleware('tenancy:multi')->group(function () {
        Route::get('', 'Account\Subscription@index')->name('organization.subscription.summary');
        Route::delete('', 'Account\Subscription@cancel')->name('organization.cancel');
        Route::get('plans', 'Account\Subscription@plans')->name('organization.subscription.plans');
        Route::get('payment/method', 'Account\PaymentMethod@show')->name('organization.payment_method');
        Route::get('payment/', 'Account\PaymentMethod@edit')->name('organization.payment_method.edit');
        Route::post('payment/method', 'Account\PaymentMethod@update')->name('organization.payment_method.update');
        Route::get('payment/method/delete', 'Account\PaymentMethod@delete')->name('organization.payment_method.delete');
        Route::get('invoice/{invoice}/download', 'Account\Subscription@download')->name('organization.invoice.download');
        Route::post('billing/managers', 'Account\BillingManagers@store')->name('organization.billing.manager.store');
        Route::delete('billing/managers/{user}', 'Account\BillingManagers@destroy')->name('organization.billing.manager.destroy');
        Route::get('options', 'Account\Subscription@options')->name('organization.subscription.options.none');
        Route::prefix('{organization}')->group(function () {
            Route::delete('', 'Account\Subscription@cancel')->name('organization.subscription.cancel');
            Route::get('', 'Account\Subscription@show')->name('organization.subscription.show');
            Route::post('resubscribe', 'Account\Subscription@resubscribe')->name('organization.subscription.resubscribe');
            Route::get('options', 'Account\Subscription@options')->name('organization.subscription.options');
            Route::prefix('plans/{plan}')->group(function () {
                Route::get('', 'Account\Subscription@review')->name('organization.subscription.review');
                Route::post('', 'Account\Subscription@update')->name('organization.subscription.update');
            });
        });
    });

    Route::prefix('settings')->group(function () {
        Route::prefix('organization')->group(function () {
            Route::get('', 'Account\Organization@index')->name('settings.organization');
            Route::put('', 'Account\Organization@update')->name('settings.organization.update');
        });
        // Registering oneself is for a hosting provider's organizations, like the plans it is part of
        Route::prefix('registration')->middleware('tenancy:multi')->group(function () {
            Route::get('', 'Account\RegistrationSettings@show')->name('organization.settings.registration');
            Route::put('', 'Account\RegistrationSettings@update')->name('organization.settings.registration.update');
            Route::post('approvals/{registration}/approve', 'Account\RegistrationApprovals@approve')->name('organization.registration.approve');
            Route::post('approvals/{registration}/reject', 'Account\RegistrationApprovals@reject')->name('organization.registration.reject');
        });
        Route::prefix('suborganizations')->middleware(['toggle:sub-organizations', 'tenancy:multi'])->group(function () {
            Route::get('', 'Account\Organization\Suborganization@index')->name('settings.suborganizations');
            Route::post('', 'Account\Organization\Suborganization@store')->name('settings.suborganizations.store');
            Route::get('{organization}', 'Account\Organization\Suborganization@edit')->name('settings.suborganizations.edit');
            Route::put('{organization}', 'Account\Organization\Suborganization@update')->name('settings.suborganizations.update');
            Route::delete('{organization}', 'Account\Organization\Suborganization@destroy')->name('settings.suborganizations.destroy');
        });
        Route::prefix('domains')->group(function () {
            Route::get('', 'Account\Web\Domains@index')->name('organization.settings.web.domains');
            // Registering and transferring a domain in need the registrar feature. Connecting one you own does not.
            Route::middleware('toggle:domain-registrar')->group(function () {
                Route::get('availability', 'Account\Web\Register@availability')->name('organization.settings.web.availability');
                Route::post('availability', 'Account\Web\Register@select')->name('organization.settings.web.select');
                Route::post('check', 'Account\Web\Register@check')->name('organization.settings.web.check');
                Route::get('register/{domain}', 'Account\Web\Register@setup')->name('organization.settings.web.registration');
                Route::post('register/{domain}', 'Account\Web\Register@register')->name('organization.settings.web.register');
                Route::get('transfer', 'Account\Web\Transfer@setup')->name('organization.settings.web.transfer.setup');
                Route::post('transfer', 'Account\Web\Transfer@transfer')->name('organization.settings.web.transfer');
                Route::post('transfer/price', 'Account\Web\Transfer@price')->name('organization.settings.web.transfer.price');
            });
            Route::get('connect', 'Account\Web\Connect@setup')->name('organization.settings.web.connect');
            Route::post('connect', 'Account\Web\Connect@add')->name('organization.settings.web.connect.add');
            Route::prefix('{domain:name}')->group(function () {
                Route::resource('subdomains', 'Account\Web\Subdomains');
                Route::get('', 'Account\Web\Domains@edit')->name('settings.web.domain.edit');
                Route::post('', 'Account\Web\Domains@update')->name('organization.settings.web.domain.update');
                Route::post('renew', 'Account\Web\Domains@renew')->name('organization.settings.web.domains.renew');
                Route::post('reactivate', 'Account\Web\Domains@reactivate')->name('organization.settings.web.domains.reactivate');
                Route::post('remove', 'Account\Web\Domains@remove')->name('organization.settings.web.domains.remove');
                Route::post('request_transfer', 'Account\Web\Domains@request_transfer')->name('organization.settings.web.domains.request_transfer');
                Route::post('self_manage', 'Account\Web\Domains@self_manage')->name('organization.settings.web.domains.self_manage');
                Route::post('transfer_in', 'Account\Web\Domains@transfer_in')->name('organization.settings.web.domains.transfer_in');
                Route::post('enable_email', 'Account\Web\Domains@enable_email')->name('organization.settings.web.domains.enable_email');
            });
        });
        Route::prefix('email')->middleware('toggle:emails')->group(function () {
            Route::get('setup', 'Account\Email\Accounts@setup')->name('settings.email.setup');
            Route::get('activate', 'Account\Email\Accounts@activate')->name('organization.settings.email.activate');
            Route::prefix('forwarders')->group(function () {
                Route::get('', 'Account\Email\Forwarders@index')->name('organization.email.forwarder');
                Route::post('', 'Account\Email\Forwarders@store')->name('organization.email.forwarder.store');
                Route::delete('{forwarder}', 'Account\Email\Forwarders@destroy')->name('organization.email.forwarder.destroy');
                Route::delete('{forwarder}/destinations/{destination}', 'Account\Email\Forwarders@removeDestination')->name('organization.email.forwarder.destination.remove');
            });
            Route::resource('accounts', 'Account\Email\Accounts');
        });
    });

    Route::prefix('discover')->group(function () {
        Route::get('', 'Account\Discover@index')->name('discover.apps');
        Route::prefix('{app:slug}')->group(function () {
            Route::get('', 'Account\Discover@show');
            Route::prefix('plans')->group(function () {
                Route::get('', 'Account\Discover@plans');
                Route::prefix('{plan}')->group(function () {
                    Route::get('review', 'Account\Discover@review');
                    Route::post('activate', 'Account\Discover@activate');
                });
            });
        });
    });

    Route::prefix('users')->group(function () {
        Route::get('basic', 'Account\Users@basic')->name('users.basic');
        Route::prefix('{user}')->group(function () {
            Route::prefix('permissions')->group(function () {
                Route::get('', 'Account\Permissions@edit')->name('users.permissions.edit');
                Route::post('', 'Account\Permissions@update')->name('users.permissions.update');
            });
            Route::prefix('groups')->group(function () {
                Route::get('', 'Account\User\Groups@edit')->name('users.groups.edit');
                Route::get('{groupid}/add', 'Account\User\Groups@add')->name('users.groups.add');
                Route::get('{groupid}/remove', 'Account\User\Groups@remove')->name('users.groups.remove');
            });
            Route::get('create/accountemail/{domain}', 'Account\Users@createAccountEmail');
            Route::get('remove/accountemail/{domain}', 'Account\Users@removeAccountEmail');
            Route::get('reset_password', 'Account\Users@resetPassword');
        });
        Route::post('retrieve', 'Account\Users@retrieve')->name('user.retrieve');
    });

    Route::prefix('notifications')->group(function () {
        Route::get('', 'Account\Notifications@index')->name('notifications.index');
        Route::delete('', 'Account\Notifications@destroy')->name('notifications.destroy');
    });

    Route::prefix('mailboxes/{mailbox}/aliases')->group(function () {
        Route::post('', 'Account\Email\Aliases@store')->name('mailbox.aliases.store');
        Route::delete('{address}', 'Account\Email\Aliases@destroy')->name('mailbox.aliases.destroy');
    });

    Route::prefix('profile')->group(function () {
        Route::get('', 'Profile@index')->name('profile');
        Route::post('update/passwd', 'Profile@updatePassword')->name('profile.update.password');
        Route::post('org-email/accept', 'Account\User\OrgEmail@accept')->name('profile.org_email.accept');
        Route::post('org-email/undo', 'Account\User\OrgEmail@undo')->name('profile.org_email.undo');
        Route::post('recovery-email', 'Profile@requestRecoveryEmail')->name('profile.recovery.request');
        Route::post('', 'Profile@update')->name('profile.update');
    });

    Route::prefix('support/tickets')->middleware('toggle:tickets')->group(function () {
        Route::get('', 'Account\Tickets@index')->name('organization.tickets.index');
        Route::get('create', 'Account\Tickets@create')->name('organization.tickets.create');
        Route::post('', 'Account\Tickets@store')->middleware('throttle:'.config('tickets.throttle.create').',tickets-create:')->name('organization.tickets.store');
        // Shared by customers and staff; access is decided per file
        Route::post('uploads', 'Account\TicketAttachments@store')->middleware('throttle:'.config('tickets.throttle.upload').',tickets-upload:')->name('tickets.uploads.store');
        Route::delete('uploads/{attachment}', 'Account\TicketAttachments@destroy')->name('tickets.uploads.destroy');
        Route::get('attachments/{attachment}', 'Account\TicketAttachments@show')->name('tickets.attachments.show');
        // Polled by open pages and the navigation badge; shared by customers and staff
        Route::get('summary', 'Account\Tickets@summary')->middleware('throttle:'.config('tickets.throttle.poll').',tickets-poll:')->name('tickets.summary');
        Route::put('preferences', 'Account\Tickets@updatePreferences')->name('tickets.preferences');
        Route::prefix('{number}')->where(['number' => '[0-9]+'])->group(function () {
            Route::get('', 'Account\Tickets@show')->name('organization.tickets.show');
            Route::put('', 'Account\Tickets@update')->name('organization.tickets.update');
            Route::post('messages', 'Account\Tickets@reply')->middleware('throttle:'.config('tickets.throttle.reply').',tickets-reply:')->name('organization.tickets.reply');
            Route::put('messages/{message}', 'Account\Tickets@updateMessage')->name('organization.tickets.messages.update');
            Route::post('close', 'Account\Tickets@close')->name('organization.tickets.close');
            Route::post('reopen', 'Account\Tickets@reopen')->name('organization.tickets.reopen');
            Route::post('rating', 'Account\Tickets@rate')->name('organization.tickets.rating');
            Route::get('poll', 'Account\Tickets@poll')->middleware('throttle:'.config('tickets.throttle.poll').',tickets-poll:')->name('organization.tickets.poll');
            Route::put('watchers', 'Account\Tickets@updateWatchers')->name('organization.tickets.watchers');
            Route::put('subscription', 'Account\Tickets@updateSubscription')->name('organization.tickets.subscription');
        });
    });

    Route::post('/support/ticket/submit', 'Account\Support@submit')->name('organization.support.submit');

    Route::get('/', 'HomeController@index')->name('home');
});

// Called by GitHub/GitLab, not by a person: no session, no CSRF token. The address
// holds a secret and the call must carry the tracker's own signature (see TicketInbound).
Route::post('webhooks/tickets/{integration}/{token}', TicketInbound::class)
    ->where(['integration' => '[0-9]+', 'token' => '[A-Za-z0-9]{20,80}'])
    ->middleware(['toggle:tickets', 'throttle:120,1,tickets-inbound:'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('tickets.inbound');

Route::prefix('public')->namespace('App\Http\Controllers')->group(function () {
    Route::get('{account}/{email}/changepassword', 'Pub\ChangePassword@edit')->name('public.password.edit');
    Route::get('setpassword/{code}', 'Pub\ChangePassword@set')->name('public.password.set');
    Route::post('setpassword/{code}/save', 'Pub\ChangePassword@store')->name('public.password.store');
    Route::post('{account}/{email}', 'Pub\ChangePassword@update')->name('public.password.update');
    Route::get('/users/done/{code}', 'Pub\ChangePassword@done')->name('public.changepassword.done');

    Route::prefix('org/{organization:slug}')->middleware(['tenancy:multi', EnsureRegistrationOpen::class])->group(function () {
        Route::get('register', 'Pub\Register@show')->name('public.org.register');
        Route::post('register', 'Pub\Register@submit')->name('public.org.register.submit');
        Route::get('register/pending', 'Pub\Register@pending')->name('public.org.register.pending');
        Route::get('register/awaiting', 'Pub\Register@awaiting')->name('public.org.register.awaiting');
        Route::post('register/resend', 'Pub\Register@resend')->name('public.org.register.resend');
        Route::get('register/verify/{token}', 'Pub\Register@verify')->name('public.org.register.verify');
        Route::post('register/verify/{token}', 'Pub\Register@complete')->name('public.org.register.complete');
        Route::post('register/verify/{token}/renew', 'Pub\Register@renew')->name('public.org.register.renew');
    });
});

// Prefix is also matched by string in SecurityHeaders::apply() - keep both in sync.
Route::group(['prefix' => 'laravel-filemanager', 'middleware' => ['auth']], function () {
    Lfm::routes();
});

// Opened from an email, which the browser treats as arriving from another site: the session cookie is
// SameSite=strict, so it isn't sent, and starting a session here would replace the one the person has.
// The signed link is what identifies them, and the page it shows has a link back into the panel.
Route::get('profile/recovery-email/{username}/{hash}', 'App\Http\Controllers\Profile@confirmRecoveryEmail')
    ->middleware('signed')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
    ->name('profile.recovery.confirm');

// The same for the link sent to an outside address that mail is to be forwarded to: whoever opens it has no
// account here, so there is no session to start. The signed link says which destination it is for.
Route::get('forwarders/confirm/{destination}/{token}', 'App\Http\Controllers\Account\Email\ForwarderConfirmation@show')
    ->middleware('signed')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
    ->name('forwarder.destination.confirm');

Route::get('setup', 'App\Http\Controllers\Setup@settings')->name('initial.setup');
Route::post('install', 'App\Http\Controllers\Setup@build')->name('initial.build');

Auth::routes(['verify' => true]);
Route::get('registered', 'App\Http\Controllers\Auth\RegisteredAccountController@registered')->name('auth.registered');

Route::get('/auth/{provider}', 'App\Http\Controllers\Auth\SsoController@redirect');
Route::get('/auth/{provider}/callback', 'App\Http\Controllers\Auth\SsoController@callback');
