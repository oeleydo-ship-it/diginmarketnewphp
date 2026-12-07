<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Rules\PassesTurnstile;
use App\Support\DatabaseSettings;
use App\Support\RegistrationGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationBotProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['slug' => 'customer'], ['name' => 'Customer']);
        Notification::fake();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function signUp(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ], $this->registrationFormFields(), $overrides);
    }

    private function configureTurnstile(): void
    {
        config(['services.turnstile.site_key' => '1x00000000000000000000AA', 'services.turnstile.secret_key' => 'test-secret']);
    }

    public function test_real_person_can_register_and_must_verify_email(): void
    {
        $this->post('/register', $this->signUp())->assertRedirect('/dashboard')->assertSessionHasNoErrors();

        $user = User::where('email', 'maria@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
    }

    public function test_register_form_renders_honeypot_and_form_token_without_turnstile_when_unconfigured(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('name="'.RegistrationGuard::HONEYPOT_FIELD.'"', false)
            ->assertSee('name="'.RegistrationGuard::TOKEN_FIELD.'"', false)
            ->assertDontSee('cf-turnstile');

        $this->assertStringNotContainsString('challenges.cloudflare.com', (string) $this->get('/register')->headers->get('Content-Security-Policy'));
    }

    public function test_filled_honeypot_is_rejected(): void
    {
        $this->post('/register', $this->signUp([RegistrationGuard::HONEYPOT_FIELD => 'https://spam.example']))
            ->assertSessionHasErrors('registration');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_missing_form_token_is_rejected(): void
    {
        $fields = $this->signUp();
        unset($fields[RegistrationGuard::TOKEN_FIELD]);

        $this->post('/register', $fields)->assertSessionHasErrors('registration');
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_form_submitted_faster_than_a_person_can_type_is_rejected(): void
    {
        $this->post('/register', $this->signUp($this->registrationFormFields(secondsAgo: 0)))
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_stale_form_token_is_rejected(): void
    {
        $this->post('/register', $this->signUp($this->registrationFormFields(secondsAgo: 3 * 60 * 60)))
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_forged_form_token_is_rejected(): void
    {
        $this->post('/register', $this->signUp([RegistrationGuard::TOKEN_FIELD => (string) (now()->getTimestamp() - 60)]))
            ->assertSessionHasErrors('registration');
        $this->post('/register', $this->signUp([RegistrationGuard::TOKEN_FIELD => Crypt::encryptString('not-a-time')]))
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function spamNames(): array
    {
        return [
            'spam message with link' => ['* * * test message 1: https://myxa.cc/ * * * hs=92047714c4061da7067e740f66a0c352* xxx*'],
            'letters and digits junk' => ['NARETGR473204NERTHRRTH'],
            'plain url' => ['http://cheap-pills.example'],
            'www link' => ['Visit www.spam-site'],
            'bare domain' => ['Best deals at shop.com'],
            'long unbroken string' => ['Abcdefghijklmnopqrstuvwxyzabcdefghij'],
            'symbols only' => ['***'],
        ];
    }

    #[DataProvider('spamNames')]
    public function test_spam_names_are_rejected(string $name): void
    {
        $this->post('/register', $this->signUp(['name' => $name]))->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function realNames(): array
    {
        return [
            'single name' => ['Jhay'],
            'accents, apostrophe and hyphen' => ["José María O'Neil-Smith"],
            'initial with period' => ['Orlando B. Eleydo'],
            'non-latin script' => ['山田 太郎'],
        ];
    }

    #[DataProvider('realNames')]
    public function test_real_names_are_accepted(string $name): void
    {
        $this->post('/register', $this->signUp(['name' => $name]))->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', ['email' => 'maria@example.com', 'name' => $name]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function disposableEmails(): array
    {
        return [
            'merepost' => ['2ry-e95v0d4d2y@merepost.com'],
            'nolettersbox' => ['ingebert552253@nolettersbox.com'],
            'mailinator uppercase' => ['bot@MAILINATOR.com'],
            'subdomain of a blocked domain' => ['bot@inbox.yopmail.com'],
        ];
    }

    #[DataProvider('disposableEmails')]
    public function test_disposable_email_domains_are_rejected(string $email): void
    {
        $this->post('/register', $this->signUp(['email' => $email]))->assertSessionHasErrors('email');
        $this->assertSame(0, User::count());
    }

    public function test_admin_can_block_extra_email_domains(): void
    {
        Setting::put('security.blocked_email_domains', "spammy-mail.test\n@junkbox.test", 'security');

        $this->post('/register', $this->signUp(['email' => 'bot@spammy-mail.test']))->assertSessionHasErrors('email');
        $this->post('/register', $this->signUp(['email' => 'bot@junkbox.test']))->assertSessionHasErrors('email');
        $this->assertSame(0, User::count());
    }

    public function test_register_form_shows_turnstile_and_allows_it_in_csp_when_configured(): void
    {
        $this->configureTurnstile();

        $response = $this->get('/register')
            ->assertOk()
            ->assertSee('class="cf-turnstile"', false)
            ->assertSee('data-sitekey="1x00000000000000000000AA"', false)
            ->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression('~script-src[^;]*https://challenges\.cloudflare\.com~', $csp);
        $this->assertMatchesRegularExpression('~frame-src[^;]*https://challenges\.cloudflare\.com~', $csp);
    }

    public function test_turnstile_keys_from_admin_settings_enable_the_check(): void
    {
        Setting::put('security.turnstile_site_key', 'admin-site-key', 'security');
        Setting::put('security.turnstile_secret_key', 'admin-secret', 'security', true);
        DatabaseSettings::apply();

        $this->assertTrue(RegistrationGuard::turnstileEnabled());
        $this->get('/register')->assertSee('data-sitekey="admin-site-key"', false);
    }

    public function test_missing_turnstile_response_is_rejected_when_configured(): void
    {
        $this->configureTurnstile();
        Http::fake();

        $this->post('/register', $this->signUp())->assertSessionHasErrors(RegistrationGuard::TURNSTILE_FIELD);

        Http::assertNothingSent();
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_passing_turnstile_check_registers_the_user(): void
    {
        $this->configureTurnstile();
        Http::fake([PassesTurnstile::VERIFY_URL => Http::response(['success' => true])]);

        $this->post('/register', $this->signUp([RegistrationGuard::TURNSTILE_FIELD => 'valid-token']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/dashboard');

        Http::assertSent(fn (Request $request): bool => $request->url() === PassesTurnstile::VERIFY_URL
            && $request['secret'] === 'test-secret'
            && $request['response'] === 'valid-token');
        $this->assertDatabaseHas('users', ['email' => 'maria@example.com']);
    }

    public function test_failed_turnstile_check_is_rejected(): void
    {
        $this->configureTurnstile();
        Http::fake([PassesTurnstile::VERIFY_URL => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

        $this->post('/register', $this->signUp([RegistrationGuard::TURNSTILE_FIELD => 'bad-token']))
            ->assertSessionHasErrors(RegistrationGuard::TURNSTILE_FIELD);

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_unreachable_turnstile_fails_closed(): void
    {
        $this->configureTurnstile();
        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->post('/register', $this->signUp([RegistrationGuard::TURNSTILE_FIELD => 'any-token']))
            ->assertSessionHasErrors(RegistrationGuard::TURNSTILE_FIELD);

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_register_posts_are_rate_limited_per_ip(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post('/register', $this->signUp(['email' => "bot{$attempt}@example.com", RegistrationGuard::HONEYPOT_FIELD => 'x']))
                ->assertSessionHasErrors('registration');
        }

        $this->post('/register', $this->signUp())->assertTooManyRequests();
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/register', $this->signUp())
            ->assertRedirect('/dashboard');
    }

    public function test_unverified_seller_must_verify_email_before_using_the_seller_studio(): void
    {
        $sellerRole = Role::firstOrCreate(['slug' => 'seller'], ['name' => 'Seller']);
        $unverified = User::factory()->unverified()->create();
        $unverified->roles()->attach($sellerRole);

        $this->actingAs($unverified)->get('/seller')->assertRedirect(route('verification.notice'));
        $this->actingAs($unverified)->get(route('seller.products.create'))->assertRedirect(route('verification.notice'));

        $verified = User::factory()->create();
        $verified->roles()->attach($sellerRole);
        $this->actingAs($verified)->get('/seller')->assertOk();
    }

    public function test_unverified_customer_cannot_check_out(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('checkout.store'))
            ->assertRedirect(route('verification.notice'));
    }
}
