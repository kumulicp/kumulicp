<?php

use App\Application;
use App\ChartSource;
use App\User;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use OffloadProject\Toggle\Facades\Toggle;
use Tests\Support\TestSupports;
use Tests\Support\VersionUpdates\ChartArchive;
use Tests\TestCase;

/**
 * Settings → App Catalogs: the chart repositories apps are imported from, each of which can be
 * turned off, synced now, and shows why its last sync failed.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    $this->actingAs(User::where('username', 'demo')->firstOrFail());
    Queue::fake();
    Toggle::enable('helmforge');

    $this->source = ChartSource::where('slug', 'helmforge')->firstOrFail();
});

it('lists every catalog with its schema, app count, last sync and last error', function () {
    $this->source->update(['last_synced_at' => now(), 'last_sync_error' => 'Connection refused']);
    Application::factory()->create(['slug' => 'from-forge', 'source' => 'helmforge', 'chart_source_id' => $this->source->id]);
    ChartSource::create(['name' => 'Other charts', 'slug' => 'other', 'url' => 'https://charts.test', 'enabled' => false]);

    $this->get('/admin/settings/app-catalogs')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Settings/AppCatalogs')
            ->where('catalog_feature_enabled', true)
            ->has('sources', 2)
            ->where('sources.0.name', 'HelmForge')
            ->where('sources.0.schema', 'HelmForge')
            ->where('sources.0.enabled', true)
            ->where('sources.0.app_count', 1)
            ->where('sources.0.last_sync_error', 'Connection refused')
            ->whereNot('sources.0.last_synced_at', null)
            ->where('sources.1.name', 'Other charts')
            ->where('sources.1.schema', null)
            ->where('sources.1.enabled', false));
});

it('says when the HelmForge feature is off', function () {
    Toggle::disable('helmforge');

    $this->get('/admin/settings/app-catalogs')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('catalog_feature_enabled', false));
});

it('turns a catalog off and on', function () {
    $this->source->update(['sync_queued_at' => now()]);

    $this->put("/admin/settings/app-catalogs/{$this->source->id}", ['enabled' => false])
        ->assertRedirect('/admin/settings/app-catalogs')
        ->assertSessionHas('success');

    expect($this->source->fresh()->enabled)->toBeFalse()
        ->and($this->source->fresh()->sync_queued_at)->toBeNull();

    $this->put("/admin/settings/app-catalogs/{$this->source->id}", ['enabled' => true])
        ->assertSessionHas('success');

    expect($this->source->fresh()->enabled)->toBeTrue();
});

it('rejects an enabled value that is not a boolean', function (mixed $enabled) {
    $this->put("/admin/settings/app-catalogs/{$this->source->id}", ['enabled' => $enabled])
        ->assertSessionHasErrors('enabled');

    expect($this->source->fresh()->enabled)->toBeTrue();
})->with([null, 'maybe', 5]);

it('queues a sync of the catalog and marks it as queued', function () {
    $this->post("/admin/settings/app-catalogs/{$this->source->id}/sync")
        ->assertRedirect('/admin/settings/app-catalogs')
        ->assertSessionHas('success');

    expect($this->source->fresh()->sync_queued_at)->not->toBeNull();
    Queue::assertPushed(QueuedCommand::class);
});

it('does not sync a catalog it cannot', function (string $reason) {
    match ($reason) {
        'turned off' => $this->source->update(['enabled' => false]),
        'unsupported schema' => $this->source->update(['slug' => 'other']),
        'HelmForge off' => Toggle::disable('helmforge'),
    };

    $this->post("/admin/settings/app-catalogs/{$this->source->id}/sync")
        ->assertRedirect('/admin/settings/app-catalogs')
        ->assertSessionHas('error');

    expect($this->source->fresh()->sync_queued_at)->toBeNull();
    Queue::assertNotPushed(QueuedCommand::class);
})->with(['turned off', 'unsupported schema', 'HelmForge off']);

it('clears the queued mark and records the error once a failed sync has run', function () {
    $this->source->update(['url' => 'https://repo.test', 'sync_queued_at' => now()]);
    Http::fake(['repo.test/index.yaml' => Http::response('', 500)]);

    $this->artisan('catalog:sync', ['source' => 'helmforge'])->assertFailed();

    $source = $this->source->fresh();
    expect($source->sync_queued_at)->toBeNull()
        ->and($source->last_sync_error)->not->toBeNull();
});

it('clears the queued mark and the last error once a sync succeeds', function () {
    $this->source->update(['url' => 'https://repo.test', 'sync_queued_at' => now(), 'last_sync_error' => 'Connection refused']);
    Http::fake([
        'repo.test/index.yaml' => Http::response(ChartArchive::index('gitea', ['1.0.0'])),
        'repo.test/gitea-1.0.0.tgz' => Http::response(ChartArchive::make('gitea', '1.0.0', ['replicaCount' => 1])),
    ]);

    $this->artisan('catalog:sync', ['source' => 'helmforge'])->assertSuccessful();

    $source = $this->source->fresh();
    expect($source->sync_queued_at)->toBeNull()
        ->and($source->last_sync_error)->toBeNull()
        ->and($source->last_synced_at)->not->toBeNull();
});
