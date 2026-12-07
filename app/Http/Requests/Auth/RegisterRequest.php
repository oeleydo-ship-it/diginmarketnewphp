<?php

namespace App\Http\Requests\Auth;

use App\Rules\NotDisposableEmail;
use App\Rules\PassesTurnstile;
use App\Rules\PersonName;
use App\Support\RegistrationGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:80', new PersonName],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email', new NotDisposableEmail],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ];

        if (RegistrationGuard::turnstileEnabled()) {
            $rules[RegistrationGuard::TURNSTILE_FIELD] = ['required', new PassesTurnstile($this->ip())];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            RegistrationGuard::TURNSTILE_FIELD.'.required' => 'Please complete the human check and try again.',
        ];
    }

    /**
     * Honeypot and fill-time checks. Bots that fill every field or post instantly
     * get one generic message, so the response does not reveal which check failed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $honeypotFilled = filled($this->input(RegistrationGuard::HONEYPOT_FIELD));
                $tokenValid = RegistrationGuard::formTokenIsValid($this->input(RegistrationGuard::TOKEN_FIELD));

                if ($honeypotFilled || ! $tokenValid) {
                    $validator->errors()->add('registration', 'We could not create your account. Please reload the page, wait a moment, and try again.');
                }
            },
        ];
    }
}
