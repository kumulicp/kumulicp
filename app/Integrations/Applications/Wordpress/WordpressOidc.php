<?php

namespace App\Integrations\Applications\Wordpress;

use App\Support\Facades\Application;

/**
 * What the OpenID Connect Generic plugin needs, beyond the login, token and userinfo URLs, to check
 * the signature and issuer of the ID token the SSO server hands back (plugin 3.11 and later).
 */
class WordpressOidc
{
    /**
     * @return array{jwks: string, issuer: string} Empty strings when the instance has no SSO server yet
     */
    public static function tokenValidation(\App\AppInstance $app_instance): array
    {
        $instance = Application::instance($app_instance);
        $sso_server = $instance->server('sso')?->serverInfo();
        $address = rtrim((string) $sso_server?->address, '/');
        $slug = $instance->setting('sso.slug');

        if (! $address || ! $slug) {
            return ['jwks' => '', 'issuer' => ''];
        }

        $provider = "$address/application/o/$slug/";

        return [
            'jwks' => $provider.'jwks/',
            // Authentik signs "iss" as the provider's URL, or as the server's root when the issuer mode is global
            'issuer' => $sso_server->setting('issuer_mode') === 'per_provider' ? $provider : "$address/",
        ];
    }
}
