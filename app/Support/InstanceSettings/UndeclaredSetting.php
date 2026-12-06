<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use RuntimeException;

/**
 * A key was written to an app instance's settings that neither the core nor the app's profile declares
 * (AppProfile::instanceSettings()), where `instance_settings.strict` is on.
 */
class UndeclaredSetting extends RuntimeException
{
    public function __construct(public readonly string $key, AppInstance $app_instance)
    {
        parent::__construct("The setting '{$key}' is not declared by the app of app instance {$app_instance->id}. Declare it in the profile's instanceSettings().");
    }
}
