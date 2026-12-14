<?php

namespace App\Integrations\Applications\CiviCRMStandalone;

use App\Integrations\Applications\Application;
use App\Support\Facades\Application as ApplicationFacade;

class CiviCRMStandalone extends Application
{
    public $name = 'civicrm-standalone';

    public function basePath()
    {
        return $this->app_instance->address().'/civicrm';
    }

    public function headers()
    {
        return [
            'X-Civi-Auth' => 'Basic '.base64_encode(ApplicationFacade::profileFor($this->app_instance)->adminUsername($this->app_instance).':'.$this->app_instance->api_password()),
            'X-Requested-With' => 'XMLHttpRequest',
        ];

    }

    public function parseResponse($response)
    {
        $this->setResponse(json_decode($response, true));
    }
}
