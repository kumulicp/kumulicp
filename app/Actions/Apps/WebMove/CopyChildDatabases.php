<?php

namespace App\Actions\Apps\WebMove;

use App\Actions\ActionResult;
use App\Actions\Apps\ApplicationDatabaseMigrate;
use App\Actions\Steps\Step;
use App\AppInstance;
use App\OrgBackup;
use App\OrgServer;
use App\Server;
use App\Services\OrgServerService;
use App\Support\ChildDatabases;
use App\Task;

/**
 * Copies the databases of the apps that run in the app's release (an addon, such as a CiviCRM in a
 * WordPress) to the new database server the move was started with (`database_target_server_id`), one
 * after the other: the same backup and restore as the app's own (BackupOldDatabase and
 * RestoreNewDatabase), made for each app that has one. They all go to the one server chosen: one that
 * is already on it is left. When the move was started without a new database server there is nothing to do.
 *
 * What each copy needs to know is saved on the task before it is made, under `child_databases`, by the
 * id of the app. Nothing on the old server is changed and the apps are not pointed at the new one until
 * SwitchServer, which is also what undoes it. The copies on the new server are left, the way a
 * database migration leaves its own.
 */
class CopyChildDatabases extends Step
{
    public function run(Task $task): ActionResult
    {
        if (! $target_server_id = $task->getValue('database_target_server_id')) {
            return ActionResult::done();
        }

        $target = OrgServerService::forServer($task->organization, Server::findOrFail($target_server_id))->get();
        $copies = [];

        // The apps the move was asked for with, as they were then
        foreach (ChildDatabases::for($task->app_instance, $task->getValue('child_ids') ?? []) as $child) {
            if ($child->database_server->server_id === $target->server_id) {
                continue;
            }

            $copies[$child->id] = [
                'previous_org_server_id' => $child->database_server_id,
                'target_org_server_id' => $target->id,
            ];
        }

        if (! $copies) {
            return ActionResult::done();
        }

        // Before anything is made, so the way back and the restore know them even after a crash
        ApplicationDatabaseMigrate::remember($task, ['child_databases' => $copies]);

        return $this->advance($task);
    }

    public function check(Task $task): ActionResult
    {
        return $this->advance($task);
    }

    /**
     * Each app's backup, then its restore, in turn: done when the last is, waiting while one is
     * still going (the driver may hand the work to another service that reports back).
     */
    private function advance(Task $task): ActionResult
    {
        $copies = $task->getValue('child_databases') ?? [];

        foreach (array_keys($copies) as $child_id) {
            $child = AppInstance::findOrFail($child_id);

            foreach (['backup', 'restore'] as $action) {
                if ($result = $this->copy($task, $copies, $child, $action)) {
                    return $result;
                }
            }
        }

        return ActionResult::done();
    }

    /**
     * Starts the copy if it was not, and says where it is: null when it is complete.
     *
     * @param  array<int, array<string, mixed>>  $copies
     */
    private function copy(Task $task, array &$copies, AppInstance $child, string $action): ?ActionResult
    {
        $key = "{$action}_id";

        if (empty($copies[$child->id][$key])) {
            $previous = OrgServer::findOrFail($copies[$child->id]['previous_org_server_id']);

            if ($action === 'backup') {
                $record = ApplicationDatabaseMigrate::record($task, 'backup', $previous, ['source_org_server_id' => $previous->id, 'full_copy' => true], app_instance: $child);
                $record->delete_at = now()->addDays(ApplicationDatabaseMigrate::BACKUP_RETENTION_DAYS);
                $record->save();
            } else {
                $backup = OrgBackup::findOrFail($copies[$child->id]['backup_id']);

                if (! $backup->backup_name) {
                    return ActionResult::fail(__('messages.exception.no_backup_file'));
                }

                $record = ApplicationDatabaseMigrate::record($task, 'restore', $previous, ['target_org_server_id' => $copies[$child->id]['target_org_server_id']], $backup->backup_name, $child);
            }

            // Before it is launched, so it can be found if the launch doesn't return
            $copies[$child->id][$key] = $record->id;
            ApplicationDatabaseMigrate::remember($task, ['child_databases' => $copies]);
            ApplicationDatabaseMigrate::launch($record, $action === 'backup' ? 'run' : 'restore');
        }

        $record = OrgBackup::findOrFail($copies[$child->id][$key]);

        if ($record->status === 'completed') {
            return null;
        }

        if ($record->status !== 'running') {
            return ActionResult::fail(__('messages.database_migration.copy_failed', ['step' => __('labels.'.$action)]));
        }

        return ActionResult::wait();
    }

    // A backup and a restore each have as long as the app's own do
    public function timeoutMinutes(): ?int
    {
        return 2 * ApplicationDatabaseMigrate::COPY_TIMEOUT_MINUTES;
    }
}
