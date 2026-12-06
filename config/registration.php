<?php

// Self-registration (/public/org/{slug}/register). How often the first step may be used.
return [
    // How long a verification link works, in minutes. The email and the page that follows say so from this
    'link_minutes' => 60,

    // How long an administrator has to answer a registration that waits for approval, in days. After it the
    // registration is dropped, and the person registers again if they still want to
    'approval_days' => 14,

    // How long after a verification link has run out its registration is kept, in hours
    'prune_after_hours' => 24,

    // How soon someone can ask for the same email again from the page that says it was sent, in seconds
    'resend_cooldown_seconds' => 60,

    'throttle' => [
        // Per organization and IP address. Counted once an email is going to be sent, not for a
        // mistyped address or a failed captcha
        'ip' => [
            'attempts' => 5,
            'minutes' => 10,
        ],

        // Per organization and email address, whoever asks. Over it, the page answers as it always
        // does and sends nothing, so it says nothing about the address
        'email' => [
            'attempts' => 3,
            'minutes' => 60,
        ],
    ],
];
