<?php

use App\ChartSource;
use App\User;
use Illuminate\Support\Facades\Queue;
use OffloadProject\Toggle\Facades\Toggle;

describe('Admin App Catalogs Settings', function () {
    beforeEach(function () {
        Toggle::enable('helmforge');
        Queue::fake();

        $this->source = ChartSource::where('slug', 'helmforge')->firstOrFail();
        $this->source->update(['last_sync_error' => 'Could not fetch the repository index']);

        $this->actingAs(User::where('username', 'demo')->firstOrFail());
    });

    it('shows the catalogs with their last error, queues a sync and turns a catalog off', function () {
        $page = visit('/admin/settings/app-catalogs')
            ->assertSee('App Catalogs')
            ->assertSee('HelmForge')
            ->assertSee('https://repo.helmforge.dev')
            ->assertSee('Could not fetch the repository index')
            ->assertChecked("#catalog-enabled-{$this->source->id}")
            ->click("#catalog-sync-{$this->source->id}")
            ->assertPathIs('/admin/settings/app-catalogs')
            ->assertSee('Sync queued');

        expect($this->source->fresh()->sync_queued_at)->not->toBeNull();

        $page->script("document.querySelector('#catalog-enabled-{$this->source->id}').closest('.va-switch').querySelector('.va-switch__container').click()");
        $page->assertPathIs('/admin/settings/app-catalogs')
            ->assertSee('HelmForge is off')
            ->assertNotChecked("#catalog-enabled-{$this->source->id}");

        expect($this->source->fresh()->enabled)->toBeFalse();
    });
});
