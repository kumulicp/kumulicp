<?php

/*
 * How a volume that follows the quota is sized by what it holds (docs/volume-sizing-plan.md). It is asked
 * for what is guaranteed (the plan's base storage), and grown, while the app runs, when what is used leaves
 * too little free. It is never asked for more than the subscription allows, and never for less than it has.
 */
return [
    // Free space that is always kept, in Gi, and the share of the claim that is kept free when that is more
    'min_free_gi' => (int) env('VOLUMES_MIN_FREE_GI', 5),
    'headroom_ratio' => (float) env('VOLUMES_HEADROOM_RATIO', 0.15),

    // What a claim is grown by is rounded up to this many Gi
    'step_gi' => (int) env('VOLUMES_STEP_GI', 5),
];
