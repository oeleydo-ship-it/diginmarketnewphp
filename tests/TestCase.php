<?php

namespace Tests;

use App\Support\RegistrationGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;

abstract class TestCase extends BaseTestCase
{
    /**
     * Fields the register form adds for bot protection, as if the form had been
     * rendered long enough ago for a person to fill it in.
     *
     * @return array<string, string>
     */
    protected function registrationFormFields(int $secondsAgo = 10): array
    {
        return [
            RegistrationGuard::TOKEN_FIELD => Crypt::encryptString((string) (now()->getTimestamp() - $secondsAgo)),
            RegistrationGuard::HONEYPOT_FIELD => '',
        ];
    }
}
