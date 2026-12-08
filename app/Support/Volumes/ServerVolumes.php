<?php

namespace App\Support\Volumes;

use App\AppInstance;
use App\Server;

/**
 * What the server's page says of the volumes on it (docs/volume-sizing-plan.md): how its volumes are sized, and
 * the ones that are not as they should be: usage that can't be read, a volume given what the subscription allows
 * because it could not be measured, or one that is low on space and could not be grown.
 */
final class ServerVolumes
{
    public const LIMIT = 50;

    /** Only a cluster has volumes that can be measured */
    public static function applies(Server $server): bool
    {
        return in_array($server->interface, ['kubernetes', 'rancher'], true);
    }

    /**
     * How the server sizes a volume that follows the quota, when it says: `usage` or `quota`.
     */
    public static function own(Server $server): ?string
    {
        $settings = is_array($server->settings) ? $server->settings : [];

        return in_array($settings['volume_sizing'] ?? null, VolumeRules::SIZINGS, true) ? $settings['volume_sizing'] : null;
    }

    /**
     * @return array{own: string|null, effective: string, problems: array<int, array<string, mixed>>, more: int}
     */
    public static function summary(Server $server): array
    {
        $problems = [];

        $instances = AppInstance::query()->active()
            ->whereHas('web_server', fn ($query) => $query->where('server_id', $server->id))
            ->with('organization')
            ->orderBy('id')
            ->get();

        foreach ($instances as $app_instance) {
            if (! $app_instance->usesOwnResources() || $app_instance->livesInParentVolume()) {
                continue;
            }

            foreach (VolumesForm::fields($app_instance, Volumes::for($app_instance)) as $field) {
                if (! $field['effective']['enabled']) {
                    continue;
                }

                $found = self::problem($field);

                if ($found === null) {
                    continue;
                }

                $problems[] = [
                    'app' => (string) $app_instance->label,
                    'organization' => (string) $app_instance->organization?->name,
                    'url' => "/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit",
                    'volume' => $field['label'],
                    'problem' => $found,
                ];
            }
        }

        return [
            'own' => self::own($server),
            'effective' => self::own($server) ?? (config('volumes.sizing') === 'usage' ? 'usage' : 'quota'),
            'problems' => array_slice($problems, 0, self::LIMIT),
            'more' => max(0, count($problems) - self::LIMIT),
        ];
    }

    /**
     * What is wrong with a volume, in the order that matters most.
     *
     * @param  array<string, mixed>  $field  as VolumesForm::fields() has it
     */
    private static function problem(array $field): ?string
    {
        // Given what the subscription allows, since it could not be measured
        if (($field['claim_problem'] ?? null) === __('admin.volumes.usage_unmeasured')) {
            return $field['claim_problem'];
        }

        return $field['growth_problem'] ?? $field['usage_problem'] ?? null;
    }
}
