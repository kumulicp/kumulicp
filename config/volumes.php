<?php

/*
 * How a volume that follows the quota is sized by what it holds (docs/volume-sizing-plan.md). It is asked
 * for what is guaranteed (the plan's base storage), and grown, while the app runs, when what is used leaves
 * too little free. It is never asked for more than the subscription allows, and never for less than it has.
 */
return [
    // `quota`: a volume that follows the quota is made as big as the subscription allows, as it always was.
    // `usage`: it is made with what the app is guaranteed (at least `initial_gi`) and grown as it is used. A server's
    // `volume_sizing` setting, a plan's or an instance's `volumes.<name>.sizing`, says otherwise for what is on it.
    'sizing' => env('VOLUMES_SIZING', 'quota'),
    'initial_gi' => (int) env('VOLUMES_INITIAL_GI', 10),

    // How long a volume sized by usage that is running may go with no reading of how full it is before it is given
    // what the subscription allows, as it would have been: its storage class may not report it
    'unmeasured_after_minutes' => (int) env('VOLUMES_UNMEASURED_AFTER_MINUTES', 120),

    // Free space that is always kept, in Gi, and the share of the claim that is kept free when that is more
    'min_free_gi' => (int) env('VOLUMES_MIN_FREE_GI', 5),
    'headroom_ratio' => (float) env('VOLUMES_HEADROOM_RATIO', 0.15),

    // What a claim is grown by is rounded up to this many Gi
    'step_gi' => (int) env('VOLUMES_STEP_GI', 5),
];
