<?php

use App\Organization;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Concerns\TestsApplicationLifecycle;
use Tests\Support\Concerns\TestsWithServerInterfaces;
use Tests\Support\TestSupports;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
uses(TestsApplicationLifecycle::class, TestsWithServerInterfaces::class);

/**
 * The admin's edit page of an app and the route behind its configuration form (docs/instance-settings-plan.md,
 * Slice 3): it is given the configurations and what the system keeps, and not the secrets, and it changes only what
 * it is allowed to.
 */
afterEach(function () {
    $this->restoreServerInterfaces();
});

beforeEach(function () {
    $this->setupFakeServerInterfaces();
    $this->fakeNotificationsAndMail();

    (new TestSupports)->seed();

    $this->user = User::find(1);
    $this->appInstance = $this->activeDemoApp();
    $this->appInstance->status = 'active';
    $this->appInstance->save();
    $this->base = "/admin/organizations/{$this->appInstance->organization_id}/apps/{$this->appInstance->id}";
});

function storedOverride($test): array
{
    return (array) ($test->appInstance->fresh()->settings['override'] ?? []);
}

describe('the edit page', function () {
    it('is given the configurations by group, and what the system keeps', function () {
        $this->appInstance->updateSetting('availability.since', '2026-01-01');

        $this->actingAs($this->user)->get("{$this->base}/edit")->assertInertia(fn ($page) => $page
            ->component('Admin/Organizations/Apps/AppEdit')
            ->where('instance_settings.groups', fn ($groups) => collect($groups)->flatMap(fn ($group) => $group['items'])->pluck('name')->contains('non-persistent-value'))
            ->where('instance_settings.system.keys', fn ($keys) => collect($keys)->pluck('key')->contains('availability')));
    });

    it('is not given a secret, in the JSON or anywhere else', function () {
        $this->appInstance->updateSettings(['sso_client_secret' => 'cipher-secret', 'site_api_key' => 'cipher-key']);

        $response = $this->actingAs($this->user)->get("{$this->base}/edit");

        $response->assertInertia(fn ($page) => $page
            ->where('app.settings', fn ($settings) => ! array_key_exists('sso_client_secret', (array) $settings) && ! array_key_exists('site_api_key', (array) $settings)));

        expect($response->getContent())->not->toContain('cipher-secret')->not->toContain('cipher-key');
    });

    it('is not given a secret on the page that shows the app either', function () {
        $this->appInstance->updateSetting('sso_client_secret', 'cipher-secret');

        $response = $this->actingAs($this->user)->get($this->base);

        expect($response->getContent())->not->toContain('cipher-secret');
    });
});

describe('pinning', function () {
    it('pins and resets configurations, and goes back to the page', function () {
        $this->appInstance->updateSetting('override.override-value', 'old');

        $this->actingAs($this->user)
            ->put("{$this->base}/settings", ['pins' => ['non-persistent-value' => 'pinned'], 'resets' => ['override-value']])
            ->assertRedirect("{$this->base}/edit")
            ->assertSessionHas('success');

        expect(storedOverride($this))->toBe(['non-persistent-value' => 'pinned']);
    });

    it('holds a pin to the rules of its configuration', function () {
        $this->actingAs($this->user)
            ->put("{$this->base}/settings", ['pins' => ['fake-config' => 'maybe']])
            ->assertSessionHasErrors('pins.fake-config');

        expect(storedOverride($this))->toBe([]);
    });

    it('refuses a name nothing declares, and writes nothing', function () {
        $this->actingAs($this->user)
            ->put("{$this->base}/settings", ['pins' => ['non-persistent-value' => 'pinned', 'nope' => 'x']])
            ->assertSessionHasErrors('pins.nope');

        expect(storedOverride($this))->toBe([]);
    });

    // Changed in the slice that has an override apply to a persistent configuration
    it('refuses a pin the code would not read', function () {
        $this->actingAs($this->user)
            ->put("{$this->base}/settings", ['pins' => ['persistent-value' => 'pinned']])
            ->assertSessionHasErrors('pins.persistent-value');
    });

    it('is not for another organization\'s app', function () {
        $other = Organization::factory()->create();

        $this->actingAs($this->user)
            ->put("/admin/organizations/{$other->id}/apps/{$this->appInstance->id}/settings", ['pins' => ['non-persistent-value' => 'pinned']])
            ->assertNotFound();
    });
});

describe('the JSON', function () {
    it('changes what the admin owns, and leaves what the system keeps', function () {
        $this->appInstance->updateSettings(['sso.slug' => 'riverside', 'availability.since' => '2026-01-01', 'override.chart.name' => 'release']);

        $this->actingAs($this->user)
            ->put($this->base, ['settings' => '{"override":{"override-value":"x"}}'])
            ->assertSessionHasNoErrors();

        $settings = $this->appInstance->fresh()->settings;

        expect($settings['sso'])->toBe(['slug' => 'riverside'])
            ->and($settings['availability'])->toBe(['since' => '2026-01-01'])
            ->and($settings['override'])->toBe(['override-value' => 'x', 'chart' => ['name' => 'release']]);
    });

    it('refuses a key the admin does not own', function () {
        $this->actingAs($this->user)
            ->put($this->base, ['settings' => '{"sso":{"slug":"mine"}}'])
            ->assertSessionHasErrors('settings');

        expect($this->appInstance->fresh()->setting('sso.slug'))->not->toBe('mine');
    });

    it('must be an object', function () {
        $this->actingAs($this->user)->put($this->base, ['settings' => '5'])->assertSessionHasErrors('settings');
    });
});
