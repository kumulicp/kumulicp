<?php

use App\Server;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestSupports;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    $this->admin = User::find(1);
    $this->server = Server::factory()->create(['type' => 'web', 'interface' => 'rancher', 'name' => 'app', 'host' => 'app.example.com']);
});

function saveServerSettings($test, ?array $settings)
{
    $server = $test->server;

    return $test->actingAs($test->admin)->put("/admin/server/servers/{$server->id}", [
        'name' => $server->name,
        'host' => $server->host,
        'address' => $server->address,
        'ip' => $server->ip,
        'internal_address' => $server->internal_address,
        'settings' => $settings,
    ]);
}

it('saves every setting of the server, not only the ones a rule names', function () {
    saveServerSettings($this, ['storage_class' => 'fast', 'volume_sizing' => 'usage'])->assertSessionHasNoErrors();

    expect($this->server->fresh()->settings)->toEqual(['storage_class' => 'fast', 'volume_sizing' => 'usage']);
});

it('saves settings that have no volume sizing', function () {
    saveServerSettings($this, ['storage_class' => 'fast'])->assertSessionHasNoErrors();

    expect($this->server->fresh()->settings)->toEqual(['storage_class' => 'fast']);
});

it('still refuses a volume sizing that is not one of the options', function () {
    saveServerSettings($this, ['volume_sizing' => 'always'])->assertSessionHasErrors('settings.volume_sizing');
});
