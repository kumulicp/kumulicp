<?php

namespace App\Updates\Aspects;

use App\AppInstance;
use App\Updates\AspectInputs;
use App\Updates\Fingerprint;

/**
 * The configurations the app is given through its update_settings job: the
 * plan's settings, the configurations that name this aspect and the features
 * that don't name another (see AspectInputs), and the instance's own choices.
 */
class SettingsAspect extends Aspect
{
    public function key(): string
    {
        return 'settings';
    }

    public function label(): string
    {
        return __('admin.update_aspects.settings');
    }

    public function appliesTo(AppInstance $app_instance): bool
    {
        return $app_instance->usesOwnResources();
    }

    /**
     * @param  bool  $live_settings  false gives the fingerprint from before only what is read counted (see AspectInputs)
     */
    public function fingerprint(AppInstance $app_instance, bool $live_settings = true): string
    {
        $plan = $app_instance->plan;

        return Fingerprint::of([
            'version_id' => $app_instance->version_id,
            'plan' => $plan ? ['id' => $plan->id, 'settings' => AspectInputs::planSettings($app_instance, $this->key())] : null,
            'instance' => AspectInputs::instanceConfigurations($app_instance, $this->key(), $live_settings, ['pvc']),
            'features' => AspectInputs::features($app_instance, $this->key()),
        ]);
    }
}
