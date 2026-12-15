<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The settings a plan will have with its next version (docs/plan-config-drafts-plan.md, section 2): a copy of the plan
 * to review and test while the live plan carries on unchanged. Nothing live reads it.
 *
 * @property int $id
 * @property int $app_plan_id
 * @property int $target_version_id
 * @property array<string, mixed> $base the plan as it was when the draft was cut
 * @property int|null $base_revision_id
 * @property array<string, mixed> $snapshot
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read AppPlan $plan
 * @property-read AppVersion $targetVersion
 * @property-read User|null $user
 */
class AppPlanDraft extends Model
{
    protected $guarded = [];

    protected $casts = [
        'base' => 'array',
        'snapshot' => 'array',
    ];

    /**
     * @return BelongsTo<AppPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AppPlan::class, 'app_plan_id');
    }

    /**
     * @return BelongsTo<AppVersion, $this>
     */
    public function targetVersion(): BelongsTo
    {
        return $this->belongsTo(AppVersion::class, 'target_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
