<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies a Cloudflare Turnstile token with the siteverify endpoint. Fails closed:
 * if Cloudflare cannot be reached the sign-up is refused rather than let through.
 */
class PassesTurnstile implements ValidationRule
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private ?string $ipAddress = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $message = 'Please complete the human check and try again.';

        if (! is_string($value) || $value === '' || strlen($value) > 2048) {
            $fail($message);

            return;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::VERIFY_URL, array_filter([
                'secret' => (string) config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => $this->ipAddress,
            ]));
        } catch (Throwable $exception) {
            report($exception);
            $fail('The human check could not be verified right now. Please try again in a moment.');

            return;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            $fail($message);
        }
    }
}
