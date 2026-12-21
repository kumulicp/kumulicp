<?php

namespace App\Integrations\Registrars\Spaceship\API;

use App\Integrations\Registrars\Spaceship\Spaceship;

class Contacts extends Spaceship
{
    public function save(array $contact): string
    {
        return $this->send('PUT', '/v1/contacts', ['json' => $contact])->json('contactId');
    }

    /**
     * TLD specific details, such as CIRA's for .ca
     */
    public function saveAttributes(array $attributes): string
    {
        return $this->send('PUT', '/v1/contacts/attributes', ['json' => $attributes])->json('contactId');
    }
}
