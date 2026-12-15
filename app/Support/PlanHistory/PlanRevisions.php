<?php

namespace App\Support\PlanHistory;

use App\AppPlan;
use App\AppPlanRevision;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Keeps the history of an app plan: a revision each time the plan is left in a state it was not in before.
 *
 * A change that leaves the snapshot as it was (a price, a secret, the name, a save that changed nothing) is not a
 * revision. A plan that was saved before history existed has no revisions, so the state it was in before its first
 * change is kept as a `baseline` first, so there is something to go back to.
 */
final class PlanRevisions
{
    public const CREATED = 'created';

    public const BASELINE = 'baseline';

    public const EDIT = 'edit';

    public const BULK_EDIT = 'bulk_edit';

    public const REVERT = 'revert';

    public const PUBLISH = 'publish';

    public const SYSTEM = 'system';

    private static ?string $source = null;

    private static ?string $note = null;

    /**
     * Run something that changes plans, so what it changes is recorded under a source (and note) of its own.
     */
    public static function as(string $source, callable $callback, ?string $note = null): mixed
    {
        [$previous_source, $previous_note] = [self::$source, self::$note];
        [self::$source, self::$note] = [$source, $note];

        try {
            return $callback();
        } finally {
            [self::$source, self::$note] = [$previous_source, $previous_note];
        }
    }

    /**
     * Records the plan as it is, if that differs from the last revision.
     *
     * @param  array<string, mixed>|null  $before  the plan as it was before the change being recorded, kept as a
     *                                             baseline when the plan has no history yet
     */
    public function record(AppPlan $plan, ?array $before = null, ?string $source = null): ?AppPlanRevision
    {
        try {
            return DB::transaction(function () use ($plan, $before, $source) {
                $latest = $plan->revisions()->orderByDesc('number')->first();

                if (! $latest && $before !== null) {
                    $latest = $this->store($plan, $before, self::BASELINE, null);
                }

                $snapshot = PlanSnapshot::of($plan);

                // By path, as a JSON column may give its keys back in another order
                if ($latest && PlanSnapshot::changed($latest->snapshot, $snapshot) === []) {
                    return null;
                }

                return $this->store($plan, $snapshot, $source ?? $this->source(), $latest);
            });
        } catch (Throwable $exception) {
            // The history is a record of the plan, not part of saving it
            report($exception);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function store(AppPlan $plan, array $snapshot, string $source, ?AppPlanRevision $previous): AppPlanRevision
    {
        return $plan->revisions()->create([
            'number' => ((int) $plan->revisions()->max('number')) + 1,
            'snapshot' => $snapshot,
            'changed' => $previous ? PlanSnapshot::changed($previous->snapshot, $snapshot) : null,
            'source' => $source,
            'user_id' => Auth::id(),
            'note' => self::$note,
        ]);
    }

    private function source(): string
    {
        return self::$source ?? (app()->runningInConsole() ? self::SYSTEM : self::EDIT);
    }
}
