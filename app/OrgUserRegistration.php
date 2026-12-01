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

    public static function generate(Organization $organization, string $email): self
    {
        self::where('organization_id', $organization->id)->where('email', $email)->delete();

        $record = new self;
        $record->organization_id = $organization->id;
        $record->email = $email;
        $record->token = Str::random(64);
        $record->expires_at = now()->addHour();
        $record->save();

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

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
