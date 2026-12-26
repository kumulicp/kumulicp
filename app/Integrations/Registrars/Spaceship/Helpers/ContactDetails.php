<?php

namespace App\Integrations\Registrars\Spaceship\Helpers;

use App\Exceptions\DomainRegistrationException;
use App\Integrations\Registrars\Namecheap\Helpers\PhoneNumber;
use App\Organization;
use App\OrgDomain;
use Illuminate\Support\Str;
use Nnjeim\World\Models\Country;

/**
 * Spaceship only takes plain ASCII in a contact, and fewer characters still in names and places, so accented
 * letters are transliterated and anything else it would refuse is dropped.
 */
class ContactDetails
{
    private const NAME = "A-Za-z'\\- ";

    private const PLACE = "A-Za-z'.\\- ";

    private const STREET = "A-Za-z0-9#&'()./:;,\\- ";

    private const POSTAL_CODE = 'A-Za-z0-9\\- ';

    public static function fromDomain(OrgDomain $domain): array
    {
        return self::build([
            'firstName' => self::clean($domain->first_name, self::NAME),
            'lastName' => self::clean($domain->last_name, self::NAME),
            'organization' => trim(Str::ascii((string) ($domain->organization_name ?: $domain->organization->name))),
            'email' => $domain->email_address,
            'address1' => self::clean($domain->address_1, self::STREET),
            'address2' => self::clean($domain->address_2, self::STREET),
            'city' => self::clean($domain->city, self::PLACE),
            'stateProvince' => self::clean($domain->state_province, self::NAME),
            'postalCode' => self::clean($domain->postal_code, self::POSTAL_CODE),
            'country' => strtoupper((string) $domain->country),
            'phone' => PhoneNumber::format($domain->country_phone_code, $domain->phone),
        ]);
    }

    /**
     * For a transfer, which has no registration form: the organization's own contact.
     */
    public static function fromOrganization(Organization $organization): array
    {
        $country = strtoupper((string) $organization->country);

        return self::build([
            'firstName' => self::clean($organization->contact_first_name, self::NAME),
            'lastName' => self::clean($organization->contact_last_name, self::NAME),
            'organization' => trim(Str::ascii((string) $organization->name)),
            'email' => $organization->contact_email ?: $organization->email,
            'address1' => self::clean($organization->street, self::STREET),
            'city' => self::clean($organization->city, self::PLACE),
            'stateProvince' => self::clean($organization->state, self::NAME),
            'postalCode' => self::clean($organization->zipcode, self::POSTAL_CODE),
            'country' => $country,
            'phone' => self::organizationPhone($organization->contact_phone_number ?: $organization->phone_number, $country),
        ]);
    }

    private static function organizationPhone(?string $number, string $country): string
    {
        // Already in Spaceship's format
        if (preg_match('/^\+\d{1,3}\.\d{4,}$/', (string) $number)) {
            return $number;
        }

        $code = $country ? Country::where('iso2', $country)->value('phone_code') : null;

        return $code ? PhoneNumber::format($code, $number) : '';
    }

    private static function clean(?string $value, string $allowed): string
    {
        return trim(preg_replace("~[^$allowed]~", '', Str::ascii((string) $value)));
    }

    private static function build(array $contact): array
    {
        foreach (['firstName', 'lastName', 'email', 'address1', 'city', 'country', 'phone'] as $field) {
            if ($contact[$field] === '') {
                throw new DomainRegistrationException(__('organization.domain.denied.contact_incomplete', ['field' => Str::headline($field)]));
            }
        }

        return array_filter($contact, fn ($value) => $value !== null && $value !== '');
    }
}
