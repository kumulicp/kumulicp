<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One state an app plan was left in, kept every time its settings, features or servers change
 * (docs/plan-config-drafts-plan.md, section 1). Revisions are only ever added.
 *
 * @property int $id
 * @property int $app_plan_id
 * @property int $number
 * @property array<string, mixed> $snapshot
 * @property array<int, string>|null $changed
 * @property string $source created, baseline, edit, bulk_edit, revert, publish or system
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read AppPlan $plan
 * @property-read User|null $user
 */
class AppPlanRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'snapshot' => 'array',
        'changed' => 'array',
    ];

    /**
     * @return BelongsTo<AppPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AppPlan::class, 'app_plan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
