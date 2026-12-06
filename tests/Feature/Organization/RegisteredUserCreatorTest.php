<?php

// The service that makes the account of someone who registered, used by the registration link and,
// later, by an administrator's approval. The flow through the page is covered in SelfRegistrationTest;
// these use the service as it is used without a request.

use App\Events\Users\UserCreated as UserCreatedEvent;
use App\Exceptions\RegisteredUserNotCreated;
use App\NewUserCode;
use App\Notifications\OrgRegistrationComplete;
use App\Organization;
use App\OrgUserRegistration;
use App\Services\Organization\RegisteredUserCreator;
use App\SuborgUser;
use App\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Support\TestSupports;

function newPersonDetails(array $overrides = []): array
{
    return array_merge(['username' => 'newperson', 'first_name' => 'New', 'last_name' => 'Person'], $overrides);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    Notification::fake();
});

it('makes the account and the code that sets its password', function () {
    $code = (new RegisteredUserCreator($this->organization))->create('new@example.com', newPersonDetails(), 'es');

    $user = User::where('username', 'newperson')->firstOrFail();

    expect($user->email)->toBe('new@example.com')
        ->and($user->name)->toBe('New Person')
        ->and($user->organization_id)->toBe($this->organization->id)
        ->and($code)->toBeInstanceOf(NewUserCode::class)
        ->and($code->username)->toBe('newperson')
        ->and($code->status)->toBe('sent');

    Notification::assertSentTo($user, OrgRegistrationComplete::class, fn ($notification) => $notification->locale === 'es');
});

it('uses up the registration it was given once the account exists', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    (new RegisteredUserCreator($this->organization))->create('new@example.com', newPersonDetails(), 'en', $registration);

    expect(OrgUserRegistration::count())->toBe(0);
});

it('does not need a phone number, or a registration', function () {
    (new RegisteredUserCreator($this->organization))->create('new@example.com', newPersonDetails(['phone_number' => null]), 'en');

    expect(User::where('username', 'newperson')->exists())->toBeTrue();
});

it('takes everything away and keeps the registration when it fails', function () {
    Event::listen(UserCreatedEvent::class, fn () => throw new RuntimeException('directory is down'));
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $attempt = fn () => (new RegisteredUserCreator($this->organization))->create('new@example.com', newPersonDetails(), 'en', $registration);

    expect($attempt)->toThrow(RegisteredUserNotCreated::class);

    expect(User::withTrashed()->where('username', 'newperson')->exists())->toBeFalse()
        ->and(NewUserCode::where('username', 'newperson')->exists())->toBeFalse()
        ->and(SuborgUser::where('username', 'newperson')->exists())->toBeFalse()
        ->and(OrgUserRegistration::count())->toBe(1);
    Notification::assertNothingSent();
});

it('says why it failed', function () {
    Event::listen(UserCreatedEvent::class, fn () => throw new RuntimeException('directory is down'));

    try {
        (new RegisteredUserCreator($this->organization))->create('new@example.com', newPersonDetails(), 'en');
    } catch (RegisteredUserNotCreated $e) {
        expect($e->getPrevious()?->getMessage())->toBe('directory is down');

        return;
    }

    $this->fail('It should have failed');
});
