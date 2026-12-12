<?php

use App\Application;
use App\AppPlan;
use App\Server;
use App\Support\PlanWebServer;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestSupports;
use Tests\TestCase;

/**
 * An app plan runs its apps on the web server it names. Where the install leaves no choice it names it
 * itself: the only web server, or for a new plan, the default one. Database and sign-on servers are the
 * admin's to choose.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    // Start from no servers of any kind, so each test says what there is
    DB::table('servers')->delete();

    $this->admin = User::find(1);
    $this->application = Application::factory()->create(['slug' => 'server-app']);
    $this->base = "/admin/apps/{$this->application->slug}/plans";
});

function webServer(string $name, bool $default = false): Server
{
    return Server::factory()->create(['type' => 'web', 'name' => $name, 'default_web_server' => $default]);
}

function newPlan($test): AppPlan
{
    $test->actingAs($test->admin)->post("{$test->base}/default")->assertSessionHasNoErrors();

    return AppPlan::where('application_id', $test->application->id)->latest('id')->firstOrFail();
}

describe('a new plan', function () {
    it('runs on the only web server there is', function () {
        $only = webServer('only');

        expect(newPlan($this)->web_server_id)->toBe($only->id);
    });

    it('runs on the default web server when there are several', function () {
        webServer('first');
        $default = webServer('second', default: true);
        webServer('third');

        expect(newPlan($this)->web_server_id)->toBe($default->id);
    });

    it('is left without one when there are several and none is the default', function () {
        webServer('first');
        webServer('second');

        expect(newPlan($this)->web_server_id)->toBeNull();
    });

    it('is not given a database or sign-on server, even when there is only one of each', function () {
        webServer('only');
        Server::factory()->create(['type' => 'database', 'interface' => 'app_database', 'name' => 'db', 'default_database_server' => 1]);
        Server::factory()->create(['type' => 'sso', 'interface' => 'authentik', 'name' => 'sso']);

        $plan = newPlan($this);

        expect($plan->database_server_id)->toBeNull()
            ->and($plan->sso_server_id)->toBeNull();
    });

    it('is not given one when it connects to a shared app, which has its own', function () {
        webServer('only');
        $plan = AppPlan::factory()->create(['application_id' => $this->application->id, 'settings' => ['server_type' => 'shared']]);

        expect(PlanWebServer::fillBlank($plan))->toBeFalse()
            ->and($plan->web_server_id)->toBeNull();
    });
});

describe('a plan saved without a web server', function () {
    beforeEach(function () {
        $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id, 'web_server_id' => null]);
        $this->url = "{$this->base}/{$this->plan->id}";
    });

    it('runs on the only web server there is', function () {
        $only = webServer('only');

        $this->actingAs($this->admin)->post($this->url, ['name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate', 'domain_enabled' => false, 'web_server' => null])
            ->assertSessionHasNoErrors();

        expect($this->plan->fresh()->web_server_id)->toBe($only->id);
    });

    it('is left as it is when there are several, even with a default', function () {
        webServer('first');
        webServer('second', default: true);

        $this->actingAs($this->admin)->post($this->url, ['name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate', 'domain_enabled' => false, 'web_server' => null])
            ->assertSessionHasNoErrors();

        expect($this->plan->fresh()->web_server_id)->toBeNull();
    });

    it('keeps the web server it was given', function () {
        webServer('first');
        $chosen = webServer('second');

        $this->actingAs($this->admin)->post($this->url, ['name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate', 'domain_enabled' => false, 'web_server' => $chosen->id])
            ->assertSessionHasNoErrors();

        expect($this->plan->fresh()->web_server_id)->toBe($chosen->id);
    });

    it('is not given a database server when saved', function () {
        webServer('only');
        Server::factory()->create(['type' => 'database', 'interface' => 'app_database', 'name' => 'db']);

        $this->actingAs($this->admin)->post($this->url, ['name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate', 'domain_enabled' => false])
            ->assertSessionHasNoErrors();

        expect($this->plan->fresh()->database_server_id)->toBeNull();
    });
});

describe('the plans that are already there', function () {
    beforeEach(function () {
        $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id, 'web_server_id' => null]);
        $this->hidden = AppPlan::factory()->create(['application_id' => $this->application->id, 'web_server_id' => null, 'hidden' => true]);
        $this->shared = AppPlan::factory()->create(['application_id' => $this->application->id, 'web_server_id' => null, 'settings' => ['server_type' => 'shared']]);
    });

    it('run on the only web server once it is added, without looking edited', function () {
        $before = $this->plan->fresh()->updated_at;
        $this->travel(5)->minutes();

        // What adding a web server does (Admin\Servers@store)
        $server = webServer('Added');
        expect(PlanWebServer::fillAllBlank())->toBe(1);

        expect($this->plan->fresh()->web_server_id)->toBe($server->id)
            ->and($this->plan->fresh()->updated_at->equalTo($before))->toBeTrue()
            // A shared app's plans have their servers set another way
            ->and($this->hidden->fresh()->web_server_id)->toBeNull()
            ->and($this->shared->fresh()->web_server_id)->toBeNull();
    });

    it('stay as they are once there is more than one web server', function () {
        webServer('first');
        webServer('second');

        expect(PlanWebServer::fillAllBlank())->toBe(0)
            ->and($this->plan->fresh()->web_server_id)->toBeNull();
    });

    it('are given the only web server on upgrade', function () {
        $only = webServer('only');

        $this->artisan('upgrade')->assertSuccessful();

        expect($this->plan->fresh()->web_server_id)->toBe($only->id);
    });
});
