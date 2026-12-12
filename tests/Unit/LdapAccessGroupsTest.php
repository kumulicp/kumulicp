<?php

use App\Ldap\LdapSupport;

beforeEach(function () {
    config([
        'ldap.connections.default.base_dn' => 'dc=example,dc=com',
        'auth.providers.ldap.extra_groups' => '',
    ]);
});

it('always includes the built-in admin and orgAdmin groups', function () {
    expect(LdapSupport::controlPanelAccessGroups())->toBe([
        'cn=admin,ou=controlPanelAccess,o=server,dc=example,dc=com',
        'cn=orgAdmin,ou=controlPanelAccess,o=server,dc=example,dc=com',
    ]);
});

it('adds extra groups after the built-in ones', function () {
    config(['auth.providers.ldap.extra_groups' => 'cn=staff,ou=groups,dc=example,dc=com | cn=ops,ou=groups,dc=example,dc=com']);

    expect(LdapSupport::controlPanelAccessGroups())->toBe([
        'cn=admin,ou=controlPanelAccess,o=server,dc=example,dc=com',
        'cn=orgAdmin,ou=controlPanelAccess,o=server,dc=example,dc=com',
        'cn=staff,ou=groups,dc=example,dc=com',
        'cn=ops,ou=groups,dc=example,dc=com',
    ]);
});
