<?php

namespace App\Rules;

use App\Models\Setting;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects addresses at throwaway-inbox providers (and their subdomains), from the
 * config list plus any domains an admin blocks in Settings → Bot Protection.
 */
class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = strtolower(trim((string) str((string) $value)->afterLast('@'), " \t\n\r\0\x0B."));
        if ($domain === '') {
            return;
        }

        foreach (static::blockedDomains() as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                $fail('Temporary or disposable email addresses cannot be used. Please use your regular email address.');

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function blockedDomains(): array
    {
        $adminDomains = preg_split('/[\s,;]+/', (string) Setting::get('security.blocked_email_domains', '')) ?: [];

        return collect(config('registration.disposable_email_domains', []))
            ->merge($adminDomains)
            ->map(fn (string $domain): string => strtolower(trim(ltrim(trim($domain), '@'), '.')))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
