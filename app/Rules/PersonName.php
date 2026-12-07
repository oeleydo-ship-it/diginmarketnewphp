<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts names people actually have: letters (any script) with spaces, hyphens,
 * apostrophes and periods. Rejects links, digits and long unbroken junk strings,
 * which is what spam bots put in the name field.
 */
class PersonName implements ValidationRule
{
    private const MAX_WORD_LENGTH = 30;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = is_string($value) ? trim($value) : '';

        if (preg_match('~(https?|ftp)\s*:|://|www\s*\.|\.(com|net|org|info|xyz|ru|cc|io|top|link|site|online|biz)\b~iu', $name)) {
            $fail('Your name cannot contain a link or web address.');

            return;
        }

        if (! preg_match("/^\p{L}[\p{L}\p{M}\s'’.\-]*$/u", $name)) {
            $fail('Please enter your real name using letters only (spaces, hyphens and apostrophes are allowed).');

            return;
        }

        if (preg_match('/[\p{L}\p{M}]{'.(self::MAX_WORD_LENGTH + 1).',}/u', $name)) {
            $fail('Please enter your real name.');
        }
    }
}
