<?php

namespace App\Support\Volumes;

/**
 * How big a volume that follows the quota should be, given what it holds (docs/volume-sizing-plan.md). Only
 * a policy: it reads and writes nothing, so what it says can be tried with any numbers. All sizes are in Gi.
 *
 *   - The floor is what the app is guaranteed (its plan's base storage): the claim is always at least that.
 *   - The ceiling is what the subscription allows, children's and additional storage included: never more.
 *   - Between them the claim keeps free space, the larger of a fixed amount and a share of itself. When what
 *     is used eats into that, it is asked for what is used plus twice that, rounded up to the step.
 *
 * A claim can not be made smaller, so none of this ever says less than what it has.
 */
final class VolumeSizing
{
    public function __construct(
        private int $min_free = 5,
        private float $headroom_ratio = 0.15,
        private int $step = 5,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('volumes.min_free_gi', 5),
            (float) config('volumes.headroom_ratio', 0.15),
            (int) config('volumes.step_gi', 5),
        );
    }

    /** The free space a claim of this size keeps */
    public function headroom(int $provisioned): int
    {
        return max($this->min_free, (int) ceil($provisioned * $this->headroom_ratio));
    }

    /** Whether what is free in a claim of this size is less than it keeps */
    public function low(float $used, int $provisioned): bool
    {
        return $provisioned > 0 && $provisioned - $used < $this->headroom($provisioned);
    }

    /**
     * What the claim should ask for, or null when it should stay as it is.
     *
     * @param  float|null  $used  what it holds, when that is known
     * @param  int  $provisioned  what it asks for now
     * @param  int  $floor  what the app is guaranteed
     * @param  int  $ceiling  what the subscription allows: 0 when that is not worked out yet, which leaves everything alone
     */
    public function target(?float $used, int $provisioned, int $floor, int $ceiling): ?int
    {
        if ($ceiling <= 0 || $provisioned <= 0) {
            return null;
        }

        $want = max($provisioned, min($floor, $ceiling));

        if ($used !== null && $want - $used < $this->headroom($want)) {
            $want = max($want, $this->roundUp($used + 2 * $this->headroom($want)));
        }

        $want = min($want, $ceiling);

        return $want > $provisioned ? $want : null;
    }

    private function roundUp(float $size): int
    {
        return (int) (ceil($size / $this->step) * $this->step);
    }
}
