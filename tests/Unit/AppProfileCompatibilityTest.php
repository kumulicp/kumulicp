<?php

use App\Integrations\Applications\Wordpress\WordpressProfile;

it('lets a module declare more capabilities for an app', function () {
    $profile = new WordpressProfile;

    expect($profile->supportsSso())->toBeFalse();

    $profile->addCompatibility('openid');

    expect($profile->supportsSso())->toBeTrue()
        ->and($profile->isCompatible('openid'))->toBeTrue()
        ->and($profile->isCompatible('helm_chart'))->toBeTrue();
});

it('does not repeat a capability that is declared twice', function () {
    $profile = new WordpressProfile;

    $profile->addCompatibility('openid')->addCompatibility('openid', 'ldap');

    expect(array_count_values($profile->compatibility())['openid'])->toBe(1)
        ->and($profile->isCompatible('ldap'))->toBeTrue();
});
