<?php

/*
|--------------------------------------------------------------------------
| Registration bot protection
|--------------------------------------------------------------------------
|
| Settings for the checks that keep automated sign-ups out: the minimum time a
| person needs to fill the register form, how long a rendered form stays
| valid, and the throwaway email domains that cannot be used to register.
| Admins can block more domains from Settings → Bot Protection.
|
*/

return [
    'min_seconds' => (int) env('REGISTRATION_MIN_SECONDS', 3),

    'max_form_age_minutes' => (int) env('REGISTRATION_MAX_FORM_AGE_MINUTES', 120),

    'disposable_email_domains' => [
        '10minutemail.com',
        '10minutemail.net',
        '20minutemail.com',
        'burnermail.io',
        'discard.email',
        'dispostable.com',
        'emailondeck.com',
        'fakeinbox.com',
        'getairmail.com',
        'getnada.com',
        'guerrillamail.biz',
        'guerrillamail.com',
        'guerrillamail.de',
        'guerrillamail.info',
        'guerrillamail.net',
        'guerrillamail.org',
        'guerrillamailblock.com',
        'grr.la',
        'harakirimail.com',
        'inboxbear.com',
        'mail.tm',
        'mailcatch.com',
        'maildrop.cc',
        'mailinator.com',
        'mailinator.net',
        'mailnesia.com',
        'mailpoof.com',
        'mailsac.com',
        'merepost.com',
        'mintemail.com',
        'mohmal.com',
        'moakt.com',
        'mytemp.email',
        'nolettersbox.com',
        'sharklasers.com',
        'spam4.me',
        'spamgourmet.com',
        'temp-mail.io',
        'temp-mail.org',
        'tempail.com',
        'tempmail.com',
        'tempmail.net',
        'tempmailo.com',
        'tempr.email',
        'throwawaymail.com',
        'tmail.ws',
        'tmpmail.net',
        'tmpmail.org',
        'trashmail.com',
        'trashmail.de',
        'trashmail.net',
        'yopmail.com',
        'yopmail.fr',
        'yopmail.net',
    ],
];
