<?php

use App\Console\Calls\ActivateBackup;
use App\Integrations\ServerManagers\AppDatabase\BackupInterface;
use App\Organization;
use App\OrgBackup;
use App\OrgServer;
use App\Server;
use App\Support\Facades\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function scheduledBackup(string $action = 'backup'): OrgBackup
{
    $organization = Organization::factory()->create();
    $org_server = OrgServer::create(['organization_id' => $organization->id, 'server_id' => Server::factory()->create()->id]);

    return OrgBackup::create([
        'organization_id' => $organization->id,
        'org_server_id' => $org_server->id,
        'action' => $action,
        'type' => 'database',
        'status' => 'scheduled',
        'scheduled_at' => now()->subMinute(),
    ]);
}

it('leaves a backup nothing can run as no_driver without trying to connect', function () {
    $backup = scheduledBackup();

    Backup::shouldReceive('driverExists')->once()->andReturn(false);
    Backup::shouldReceive('connect')->never();

    (new ActivateBackup)();

    expect($backup->fresh()->status)->toBe('no_driver');
});

it('cancels what was scheduled for an app that has since been deleted', function (string $action) {
    $backup = scheduledBackup($action);
    $backup->update(['app_instance_id' => 999999]);

    Backup::shouldReceive('connect')->never();

    (new ActivateBackup)();

    expect($backup->fresh())->toBeNull();
})->with(['backup', 'restore']);

it('saves the job and status a driver returns, and when a finished one completed', function () {
    $backup = scheduledBackup();

    $driver = Mockery::mock();
    $driver->shouldReceive('run')->once()->andReturn(['job_id' => '', 'status' => 'completed']);

    Backup::shouldReceive('driverExists')->once()->andReturn(true);
    Backup::shouldReceive('connect')->once()->andReturn($driver);

    (new ActivateBackup)();

    expect($backup->fresh()->status)->toBe('completed');
    expect($backup->fresh()->completed_at)->not->toBeNull();
});

it('leaves a backup running when the driver hands the work to another service', function () {
    $backup = scheduledBackup('restore');

    $driver = Mockery::mock();
    $driver->shouldReceive('restore')->once()->andReturn(['job_id' => 'remote-1', 'status' => 'running']);

    Backup::shouldReceive('driverExists')->once()->andReturn(true);
    Backup::shouldReceive('connect')->once()->andReturn($driver);

    (new ActivateBackup)();

    expect($backup->fresh()->status)->toBe('running');
    expect($backup->fresh()->job_id)->toBe('remote-1');
    expect($backup->fresh()->completed_at)->toBeNull();
});

it('fails a backup whose driver throws', function () {
    $backup = scheduledBackup();

    $driver = Mockery::mock();
    $driver->shouldReceive('run')->andThrow(new RuntimeException('no space'));

    Backup::shouldReceive('driverExists')->once()->andReturn(true);
    Backup::shouldReceive('connect')->once()->andReturn($driver);

    (new ActivateBackup)();

    expect($backup->fresh()->status)->toBe('failed');
});

it('has the app database driver report that it removed the file', function () {
    Storage::fake('backups');
    config(['filesystems.app_backup' => 'backups']);
    Storage::disk('backups')->put('dump.sql', 'select 1;');

    $driver = (new ReflectionClass(BackupInterface::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(BackupInterface::class, 'backup'))->setValue($driver, new OrgBackup(['backup_name' => 'dump.sql']));

    $result = $driver->delete();

    expect($result)->toBe(['job_id' => '', 'status' => 'deleted']);
    Storage::disk('backups')->assertMissing('dump.sql');
});
