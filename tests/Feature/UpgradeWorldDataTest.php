<?php

use App\Support\Facades\Settings;
use Composer\InstalledVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Nnjeim\World\Models\Country;
use Tests\Support\TestSupports;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// nnjeim/world refuses to seed below 512M, and exits the whole PHP process when it is lower. Whatever ran
// earlier in the same process may have lowered the limit (laravel-filemanager's ini overrides set 256M),
// so this test makes sure it has what the seeder needs instead of depending on test order.
function ensureWorldSeederMemory(): void
{
    $limit = ini_get('memory_limit');

    if ($limit === '-1') {
        return;
    }

    $bytes = (int) $limit * match (strtoupper(substr($limit, -1))) {
        'G' => 1024 ** 3,
        'M' => 1024 ** 2,
        'K' => 1024,
        default => 1,
    };

    if ($bytes < 512 * 1024 ** 2) {
        ini_set('memory_limit', '512M');
    }
}

beforeEach(function () {
    ensureWorldSeederMemory();
    Cache::flush();
    (new TestSupports)->seed();
});

it('loads the world data on first run and records the package version', function () {
    Country::query()->delete();

    $this->artisan('upgrade')->assertSuccessful();

    expect(Country::where('iso2', 'CA')->exists())->toBeTrue();
    expect(Settings::get('world_data_version'))->toBe(InstalledVersions::getPrettyVersion('nnjeim/world'));
});

it('does not reload the world data when the package version is unchanged', function () {
    $this->artisan('upgrade')->assertSuccessful();

    Country::where('iso2', 'CA')->delete();

    $this->artisan('upgrade')->assertSuccessful();

    expect(Country::where('iso2', 'CA')->exists())->toBeFalse();
});

it('reloads the world data when the package version changes', function () {
    $this->artisan('upgrade')->assertSuccessful();

    Country::where('iso2', 'CA')->delete();
    Settings::update('world_data_version', '0.0.1');

    $this->artisan('upgrade')->assertSuccessful();

    expect(Country::where('iso2', 'CA')->exists())->toBeTrue();
});

it('clears the cached location lists after reloading', function () {
    Cache::put('locations.countries', ['stale'], now()->addDay());
    Country::query()->delete();

    $this->artisan('upgrade')->assertSuccessful();

    expect(Cache::has('locations.countries'))->toBeFalse();
});

// The seed is of an install that was made before: a new one has no version yet
it('starts a new install with a welcome page that names the app and has the steps to get started', function () {
    Settings::remove('installed_version');
    config(['app.name' => 'Acme Cloud']);

    $this->artisan('upgrade')->assertSuccessful();

    $page = Settings::get('welcome_page');

    expect($page)
        ->toContain('Welcome to Acme Cloud!')
        ->toContain('STEP 1')
        ->toContain('href="/discover"')
        ->toContain('href="/settings/domains"')
        ->toContain('href="/users"')
        ->toContain('data-tmce-grid="true"')
        ->toContain('grid-template-columns:')
        ->not->toContain('kumuli.org');
});

it('does not touch a welcome page that is already there', function () {
    Settings::remove('installed_version');
    Settings::update('welcome_page', '<p>Ours</p>');

    $this->artisan('upgrade')->assertSuccessful();

    expect(Settings::get('welcome_page'))->toBe('<p>Ours</p>');
});

it('does not give an upgrade a welcome page it did not have', function () {
    Settings::update('installed_version', '0.159');

    $this->artisan('upgrade')->assertSuccessful();

    expect(Settings::get('welcome_page'))->toBe('');
});

it('escapes the name of the app in the welcome page', function () {
    Settings::remove('installed_version');
    config(['app.name' => 'A <b>&</b> B']);

    $this->artisan('upgrade')->assertSuccessful();

    expect(Settings::get('welcome_page'))
        ->toContain('Welcome to A &lt;b&gt;&amp;&lt;/b&gt; B!')
        ->not->toContain('A <b>');
});
