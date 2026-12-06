<?php

return [

    /*
    | Whether writing a key that neither the core nor the app's profile declares (AppProfile::instanceSettings()) is
    | refused. Off, it is logged once an hour for each key of each app, and written. Turn it on when `settings:audit`
    | reports no unknown keys and the plugins have released the declarations of the keys they write.
    */
    'strict' => (bool) env('INSTANCE_SETTINGS_STRICT', false),

];
