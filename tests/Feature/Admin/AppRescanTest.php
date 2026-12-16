<?php

use App\Application;
use App\ChartSource;
use App\User;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use OffloadProject\Toggle\Facades\Toggle;
use Tests\Support\TestSupports;
use Tests\TestCase;

/**
 * The rescan button of the app catalog: looks again for the apps that should be there, in case one
 * slipped through.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    $this->admin = User::find(1);
    Queue::fake();

    // Each test says whether there is a HelmForge source to sync, and whether HelmForge is on
    ChartSource::query()->delete();
    Toggle::disable('helmforge');
});

it('adds the apps of the registered profiles that are missing, and says how many', function () {
    Application::whereIn('slug', ['nextcloud', 'civicrm-standalone'])->delete();
    $untouched = Application::factory()->create(['slug' => 'my-own-app', 'name' => 'Mine']);

    $this->actingAs($this->admin)->post('/admin/apps/rescan')
        ->assertRedirect('/admin/apps')
        ->assertSessionHas('success');

    expect(Application::where('slug', 'nextcloud')->exists())->toBeTrue()
        ->and(Application::where('slug', 'civicrm-standalone')->exists())->toBeTrue()
        ->and(Application::where('slug', 'civicrm-standalone')->count())->toBe(1)
        ->and($untouched->fresh()->name)->toBe('Mine');
});

it('adds nothing when nothing is missing, and says so', function () {
    $this->actingAs($this->admin)->post('/admin/apps/rescan')->assertSessionHas('success');
    $count = Application::count();

    $this->actingAs($this->admin)->post('/admin/apps/rescan')
        ->assertSessionHas('success', 'Rescan complete. New apps: 0.');

    expect(Application::count())->toBe($count);
});

it('syncs the HelmForge catalog on a queue when HelmForge is on and there is a source', function () {
    Toggle::enable('helmforge');
    ChartSource::create(['name' => 'HelmForge', 'slug' => 'forge', 'url' => 'https://repo.test', 'enabled' => true]);

    $this->actingAs($this->admin)->post('/admin/apps/rescan')
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'HelmForge catalog is updating'));

    Queue::assertPushed(QueuedCommand::class);
});

it('leaves the HelmForge catalog alone when HelmForge is off', function () {
    Toggle::disable('helmforge');
    ChartSource::create(['name' => 'HelmForge', 'slug' => 'forge', 'url' => 'https://repo.test', 'enabled' => true]);

    $this->actingAs($this->admin)->post('/admin/apps/rescan')->assertSessionHas('success');

    Queue::assertNotPushed(QueuedCommand::class);
});

it('leaves the HelmForge catalog alone when no source is enabled', function () {
    Toggle::enable('helmforge');

    $this->actingAs($this->admin)->post('/admin/apps/rescan')->assertSessionHas('success');

    Queue::assertNotPushed(QueuedCommand::class);
});

it('is for admins', function () {
    $this->post('/admin/apps/rescan')->assertRedirect('/login');
});
