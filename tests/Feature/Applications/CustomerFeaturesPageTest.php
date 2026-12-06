<?php

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\Concerns\TestsApplicationLifecycle;
use Tests\Support\Concerns\TestsWithServerInterfaces;
use Tests\Support\TestSupports;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
uses(TestsApplicationLifecycle::class, TestsWithServerInterfaces::class);

/**
 * The features the customer can choose on their page of an app (docs/instance-settings-plan.md, "Features, and
 * overriding the plan's"): one an admin overrode for the app is not theirs to choose, and says so.
 */
afterEach(function () {
    $this->restoreServerInterfaces();
});

beforeEach(function () {
    $this->setupFakeServerInterfaces();
    $this->fakeNotificationsAndMail();

    (new TestSupports)->seed();

    $this->appInstance = $this->activeDemoApp();
    $this->appInstance->status = 'active';
    $this->appInstance->save();
    $this->appInstance->plan->updateSettings([
        'features' => collect(Fixtures::planFeatures())->mapWithKeys(fn (string $status, string $name) => [
            $name => ['name' => $name, 'status' => $status, 'price' => null, 'price_id' => null, 'settings' => []],
        ])->all(),
    ]);
    $this->appInstance->plan->save();
    $this->actingAs(User::where('username', 'demo')->firstOrFail());
});

function customerFeatures($test): array
{
    return $test->get("/apps/{$test->appInstance->id}/edit")->viewData('page')['props']['customizations'];
}

it('offers the features the plan makes optional', function () {
    $features = customerFeatures($this);

    expect(array_keys($features))->toBe(['optional-feature'])
        ->and($features['optional-feature'])->toMatchArray(['label' => 'Optional Feature', 'status' => false, 'locked' => false]);
});

it('says a feature an admin overrode is not theirs to choose, and what it is', function () {
    $this->appInstance->updateSettings(['features.optional-feature' => [
        'name' => 'optional-feature', 'status' => 'enabled', 'override' => true, 'settings' => [], 'previous' => ['status' => null],
    ]]);

    expect(customerFeatures($this)['optional-feature'])->toMatchArray(['status' => true, 'locked' => true]);
});
