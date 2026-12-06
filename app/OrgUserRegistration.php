<?php

namespace App;

use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OrgUserRegistration extends Model
{
    protected $table = 'org_user_registrations';

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * The token as it is in the link. Only a hash of it is stored, so a copy of this table cannot be
     * used to finish someone's registration. It is set on the registration that was just made, once,
     * for the email that carries it; one that was looked up has none.
     */
    public ?string $plainToken = null;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The registration a link in an email belongs to, if this organization has one.
     */
    public static function findByToken(Organization $organization, string $token): ?self
    {
        return self::where('organization_id', $organization->id)
            ->where('token', self::hashToken($token))
            ->first();
    }

    public static function generate(Organization $organization, string $email): self
    {
        self::where('organization_id', $organization->id)->where('email', $email)->delete();

        $plain_token = Str::random(64);

        $record = new self;
        $record->organization_id = $organization->id;
        $record->email = $email;
        $record->token = self::hashToken($plain_token);
        $record->expires_at = now()->addMinutes((int) config('registration.link_minutes'));
        $record->save();
        $record->plainToken = $plain_token;

        return $record;
    }

    /**
     * Deletes the registrations that ran out more than this many hours ago. They are kept a while after
     * that, so that someone who opens a link just after it ran out can still be told so, and offered
     * a new one, instead of being told nothing is known about it.
     */
    public static function pruneExpired(int $grace_hours): int
    {
        return self::where('expires_at', '<', now()->subHours($grace_hours))->delete();
    }

    /**
     * How long a link works, as the people it is for would say it ("1 hour"), in the language in use.
     */
    public static function lifetimeForHumans(): string
    {
        return CarbonInterval::minutes((int) config('registration.link_minutes'))
            ->cascade()
            ->locale(app()->getLocale())
            ->forHumans();
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
