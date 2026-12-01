<?php

namespace App;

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
        $record->expires_at = now()->addHour();
        $record->save();
        $record->plainToken = $plain_token;

        return $record;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
