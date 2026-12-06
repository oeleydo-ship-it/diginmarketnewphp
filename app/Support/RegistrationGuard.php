<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Bot checks for the register form that need no third party: a signed timestamp
 * issued when the form is rendered (too-fast or replayed posts fail) and the
 * Cloudflare Turnstile switch, which is on only while both keys are configured.
 */
class RegistrationGuard
{
    /** Hidden field that real people never see or fill. */
    public const HONEYPOT_FIELD = 'website';

    public const TOKEN_FIELD = 'form_token';

    public const TURNSTILE_FIELD = 'cf-turnstile-response';

    public static function formToken(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    /**
     * Whether the token was issued by this app, long enough ago for a person to
     * have typed the form, and recently enough that it is not a stale replay.
     */
    public static function formTokenIsValid(mixed $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $issuedAt = Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        if (! ctype_digit($issuedAt)) {
            return false;
        }

        $elapsedSeconds = now()->getTimestamp() - (int) $issuedAt;

        return $elapsedSeconds >= (int) config('registration.min_seconds', 3)
            && $elapsedSeconds <= (int) config('registration.max_form_age_minutes', 120) * 60;
    }

    public static function turnstileEnabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public static function turnstileSiteKey(): ?string
    {
        return static::turnstileEnabled() ? (string) config('services.turnstile.site_key') : null;
    }
}
